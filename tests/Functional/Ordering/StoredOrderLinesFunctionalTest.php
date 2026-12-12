<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Ordering;

use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Form\Domain\Webhook\WebhookEvent;
use Yiggle\Hive\Notification\Application\Mail\Composition\SubmissionMailComposer;
use Yiggle\Hive\Notification\Application\Webhook\Payload\WebhookPayloadBuilder;
use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Ordering\Domain\Model\OrderLineInterface;
use Yiggle\Hive\Ordering\Domain\Model\OrderState;
use Yiggle\Hive\Ordering\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

/**
 * What a customer paid stays what mails, exports and webhooks show, whatever the editor changes afterwards.
 */
final class StoredOrderLinesFunctionalTest extends FunctionalTestCase
{
    public function testPaidOrderKeepsItsLinesAfterPriceChangesAndDeletedOptions(): void
    {
        $this->pricedWizard();

        $crawler = $this->client->request('GET', '/_hive/form/meals');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'hive_flow[only][name]' => 'Ann',
            'hive_flow[only][meal]' => 'fish',
        ]));
        $crawler = $this->client->request('GET', (string) $this->client->getResponse()->headers->get('Location'));
        $this->client->submit($crawler->selectButton('Paid')->form());

        $submission = $this->onlySubmission();
        $order = $this->orderOf($submission);
        self::assertSame(OrderState::Paid, $order->getState());
        self::assertSame(1800, $order->getTotal()->minor);
        self::assertSame(1800, $submission->getTotalAmountMinor());

        $this->editorChangesThePrices();
        $submission = $this->onlySubmission();
        $form = $submission->getForm();

        $composer = self::getContainer()->get(SubmissionMailComposer::class);
        self::assertInstanceOf(SubmissionMailComposer::class, $composer);
        $mail = $composer->compose($form, $submission, true);
        self::assertNotNull($mail);
        $receipt = $mail->context['receipt'];
        self::assertInstanceOf(ReceiptInterface::class, $receipt);
        self::assertSame([['Meal', 'Fish', 1800]], self::lines($receipt));
        self::assertSame(1800, $receipt->getTotalMinor());

        $exporter = self::getContainer()->get(SubmissionCsvExporter::class);
        self::assertInstanceOf(SubmissionCsvExporter::class, $exporter);
        $rows = $exporter->rowsForSubmission($form, $submission);
        self::assertSame('18,00', (string) $rows[0]['Total Paid']);

        $payloads = self::getContainer()->get(WebhookPayloadBuilder::class);
        self::assertInstanceOf(WebhookPayloadBuilder::class, $payloads);
        $payload = $payloads->build($submission, WebhookEvent::Completed, 'delivery');
        self::assertIsArray($payload['receipt']);
        self::assertSame(1800, $payload['receipt']['totalMinor']);
        self::assertSame([[
            'label' => 'Meal',
            'description' => 'Fish',
            'group' => null,
            'item' => null,
            'amountMinor' => 1800,
        ]], $payload['receipt']['lines']);
    }

    public function testTamperedPostsAreRejectedAndOrdersHoldOnlyTheServersLines(): void
    {
        $this->pricedWizard();

        foreach ([
            'an option the form does not offer' => [
                'meal' => 'lobster',
            ],
            'a posted price and currency' => [
                'meal' => 'fish',
                'price' => '0.01',
                'currency' => 'USD',
            ],
        ] as $case => $tampered) {
            $this->post([
                'name' => 'Ann',
                ...$tampered,
            ]);
            self::assertResponseStatusCodeSame(422, $case);
        }
        $this->em->clear();
        self::assertSame([], $this->em->getRepository(Submission::class)->findAll());

        $this->post([
            'name' => 'Ann',
            'meal' => 'fish',
        ]);
        $order = $this->orderOf($this->onlySubmission());
        self::assertSame('EUR', $order->getCurrency());
        self::assertSame([['Meal', 'Fish', 'fish', 1800]], array_map(static fn (OrderLineInterface $line): array => [$line->getLabel(), $line->getDescription(), $line->getSourceOption(), $line->getGrossMinor()], $order->getLines()));
    }

    /**
     * @param array<string, string> $answers
     */
    private function post(array $answers): void
    {
        $crawler = $this->client->request('GET', '/_hive/form/meals');
        $form = $crawler->filter('button[name$="[finish]"]')->form();
        $values = $form->getPhpValues();
        self::assertIsArray($values['hive_flow']);
        self::assertIsArray($values['hive_flow']['only']);
        $values['hive_flow']['only'] = [...$values['hive_flow']['only'], ...$answers];
        $this->client->request('POST', $form->getUri(), $values);
    }

    /**
     * @return list<array{string, ?string, int}>
     */
    private static function lines(ReceiptInterface $receipt): array
    {
        return array_values(array_map(static fn (ReceiptLine $line): array => [$line->label, $line->description, $line->amountMinor], $receipt->getLines()));
    }

    private function editorChangesThePrices(): void
    {
        $field = $this->em->getRepository(Field::class)->find('meal-field');
        self::assertInstanceOf(Field::class, $field);
        $field->configure([
            'options' => [[
                'value' => 'veg',
                'label' => 'Vegetarian',
                'price' => '25.00',
            ]],
        ]);
        $this->em->flush();
    }

    private function orderOf(Submission $submission): OrderInterface
    {
        $orders = self::getContainer()->get(OrderRepositoryInterface::class);
        self::assertInstanceOf(OrderRepositoryInterface::class, $orders);
        $order = $orders->findBySubmission($submission);
        self::assertNotNull($order);

        return $order;
    }

    private function onlySubmission(): Submission
    {
        $this->em->clear();
        $submissions = $this->em->getRepository(Submission::class)->findAll();
        self::assertCount(1, $submissions);

        return $submissions[0];
    }

    private function pricedWizard(): void
    {
        $this->client->disableReboot();
        $hiveForm = new Form('meals');
        $hiveForm->rename('Meals');
        $this->em->persist(new FormPaymentSettings($hiveForm, new PaymentSettings(paymentMode: PaymentMode::Online, paymentProvider: FakePaymentProvider::ALIAS)));
        $hiveForm->changeMailSettings($hiveForm->getMailSettings()->withDisableAdminMails(true)->withDisableCustomerMails(true)->withIncludeReceiptInAdminMail(true)->withFromEmail('shop@example.test'));
        $step = new Step('only');
        $step->retitle('Only');
        $hiveForm->addStep($step);

        $position = 0;
        foreach ([
            'name' => [CoreFieldType::TEXT, []],
            'meal' => [CoreFieldType::CHOICE_WITH_PRICE, [
                'options' => [[
                    'value' => 'veg',
                    'label' => 'Vegetarian',
                    'price' => '15.00',
                ], [
                    'value' => 'fish',
                    'label' => 'Fish',
                    'price' => '18.00',
                ]],
            ]],
        ] as $name => [$type, $config]) {
            $field = new Field($name . '-field');
            $field->rename($name);
            $field->relabel(ucfirst($name));
            $field->changeType($type);
            $field->configure($config);
            $link = new StepField($step, $field);
            $link->placeAt($position++);
            $step->addStepField($link);
            $this->em->persist($field);
        }

        $this->em->persist($hiveForm);
        $this->em->flush();
    }
}
