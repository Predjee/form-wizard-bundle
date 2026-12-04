<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\FormPaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLine;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderState;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\ReceiptLine;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookEvent;
use Yiggle\FormWizardBundle\Mail\Application\Composition\SubmissionMailComposer;
use Yiggle\FormWizardBundle\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Webhook\Application\Payload\WebhookPayloadBuilder;

/**
 * What a customer paid stays what mails, exports and webhooks show, whatever the editor changes afterwards (FW-983).
 */
final class StoredOrderLinesFunctionalTest extends FunctionalTestCase
{
    public function testPaidOrderKeepsItsLinesAfterPriceChangesAndDeletedOptions(): void
    {
        $this->pricedWizard();

        $crawler = $this->client->request('GET', '/_wizard/meals');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'wizard_flow[only][name]' => 'Ann',
            'wizard_flow[only][meal]' => 'fish',
        ]));
        $crawler = $this->client->request('GET', (string) $this->client->getResponse()->headers->get('Location'));
        $this->client->submit($crawler->selectButton('Paid')->form());

        $submission = $this->onlySubmission();
        $order = $this->orderOf($submission);
        self::assertSame(OrderState::Paid, $order->getState());
        self::assertSame(1800, $order->getTotal()->cents);
        self::assertSame(1800, $submission->getTotalAmountCents());

        $this->editorChangesThePrices();
        $submission = $this->onlySubmission();
        $form = $submission->getForm();

        $composer = self::getContainer()->get(SubmissionMailComposer::class);
        self::assertInstanceOf(SubmissionMailComposer::class, $composer);
        $mail = $composer->compose($form, $submission, true);
        self::assertNotNull($mail);
        $receipt = $mail->context['receipt'];
        self::assertInstanceOf(WizardReceiptInterface::class, $receipt);
        self::assertSame([['Meal', 'Fish', 1800]], self::lines($receipt));
        self::assertSame(1800, $receipt->getTotalCents());

        $exporter = self::getContainer()->get(SubmissionCsvExporter::class);
        self::assertInstanceOf(SubmissionCsvExporter::class, $exporter);
        $rows = $exporter->rowsForSubmission($form, $submission);
        self::assertSame('18,00', (string) $rows[0]['Total Paid']);

        $payloads = self::getContainer()->get(WebhookPayloadBuilder::class);
        self::assertInstanceOf(WebhookPayloadBuilder::class, $payloads);
        $payload = $payloads->build($submission, WebhookEvent::Completed, 'delivery');
        self::assertIsArray($payload['receipt']);
        self::assertSame(1800, $payload['receipt']['totalCents']);
        self::assertSame([[
            'label' => 'Meal',
            'description' => 'Fish',
            'group' => null,
            'item' => null,
            'amountCents' => 1800,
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
        self::assertSame([], $this->em->getRepository(WizardSubmission::class)->findAll());

        $this->post([
            'name' => 'Ann',
            'meal' => 'fish',
        ]);
        $order = $this->orderOf($this->onlySubmission());
        self::assertSame('EUR', $order->getCurrency());
        self::assertSame([['Meal', 'Fish', 'fish', 1800]], array_map(static fn (OrderLine $line): array => [$line->getLabel(), $line->getDescription(), $line->getSourceOption(), $line->getGrossCents()], $order->getLines()));
    }

    /**
     * @param array<string, string> $answers
     */
    private function post(array $answers): void
    {
        $crawler = $this->client->request('GET', '/_wizard/meals');
        $form = $crawler->filter('button[name$="[finish]"]')->form();
        $values = $form->getPhpValues();
        self::assertIsArray($values['wizard_flow']);
        self::assertIsArray($values['wizard_flow']['only']);
        $values['wizard_flow']['only'] = [...$values['wizard_flow']['only'], ...$answers];
        $this->client->request('POST', $form->getUri(), $values);
    }

    /**
     * @return list<array{string, ?string, int}>
     */
    private static function lines(WizardReceiptInterface $receipt): array
    {
        return array_values(array_map(static fn (ReceiptLine $line): array => [$line->label, $line->description, $line->amountCents], $receipt->getLines()));
    }

    private function editorChangesThePrices(): void
    {
        $field = $this->em->getRepository(WizardField::class)->find('meal-field');
        self::assertInstanceOf(WizardField::class, $field);
        $field->setConfig([
            'options' => [[
                'value' => 'veg',
                'label' => 'Vegetarian',
                'price' => '25.00',
            ]],
        ]);
        $this->em->flush();
    }

    private function orderOf(WizardSubmission $submission): Order
    {
        $orders = self::getContainer()->get(OrderRepositoryInterface::class);
        self::assertInstanceOf(OrderRepositoryInterface::class, $orders);
        $order = $orders->findBySubmission($submission);
        self::assertNotNull($order);

        return $order;
    }

    private function onlySubmission(): WizardSubmission
    {
        $this->em->clear();
        $submissions = $this->em->getRepository(WizardSubmission::class)->findAll();
        self::assertCount(1, $submissions);

        return $submissions[0];
    }

    private function pricedWizard(): void
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('meals');
        $wizard->setTitle('Meals');
        $this->em->persist(new FormPaymentSettings($wizard, new PaymentSettings(paymentMode: PaymentMode::Required, paymentProvider: FakePaymentProvider::ALIAS)));
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableAdminMails(true)->withDisableCustomerMails(true)->withIncludeReceiptInAdminMail(true)->withFromEmail('shop@example.test'));
        $step = new WizardStep('only');
        $step->setTitle('Only');
        $wizard->addStep($step);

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
            $field = new WizardField($name . '-field');
            $field->setName($name);
            $field->setLabel(ucfirst($name));
            $field->setType($type);
            $field->setConfig($config);
            $link = new WizardStepField($step, $field);
            $link->setPosition($position++);
            $step->addStepField($link);
            $this->em->persist($field);
        }

        $this->em->persist($wizard);
        $this->em->flush();
    }
}
