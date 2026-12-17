<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Payment;

use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Payment\Application\PaymentProviderRegistry;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Payment\PaymentLookup;

final class OnlinePaymentByDefaultFunctionalTest extends FunctionalTestCase
{
    use PaymentLookup;

    public function testAPricedFormThatNeverChoseSendsTheVisitorToTheOnlyProvider(): void
    {
        $this->onlyTheFakeProvider();
        $this->pricedForm(null);

        $this->submitPricedForm();

        $submission = $this->onlySubmission();
        self::assertSame(SubmissionStatus::AwaitingPayment, $submission->getStatus());
        self::assertSame(PaymentStatus::Open, $this->payments()->latestOf($submission)?->getStatus());
        self::assertStringContainsString('/_hive/fake-payment/', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testAFormThatChoseOfflineStaysOfflineWithAProviderEnabled(): void
    {
        $this->onlyTheFakeProvider();
        $this->pricedForm(new PaymentSettings(paymentMode: PaymentMode::Offline));

        $this->submitPricedForm();

        $submission = $this->onlySubmission();
        self::assertSame(SubmissionStatus::Completed, $submission->getStatus());
        self::assertNull($this->payments()->latestOf($submission));
    }

    public function testAPricedFormCreatedOnlineWithoutChoosingKeepsTheOnlyProvider(): void
    {
        $this->onlyTheFakeProvider();
        $this->client->disableReboot();

        $this->send('POST', '/admin/api/hive/forms', [
            'title' => 'Tickets',
            'status' => 'online',
            'showReceipt' => true,
            'steps' => [[
                'id' => '7c1f0a52-3b9e-4d6a-8f21-5e0b9c4d2a17',
                'type' => 'step',
                'title' => 'Your ticket',
                'fields' => [[
                    'type' => 'choice_with_price',
                    'name' => 'ticket',
                    'label' => 'Ticket',
                    'required' => true,
                    'options' => [[
                        'type' => 'option',
                        'label' => 'Adult',
                        'value' => 'adult',
                        'price' => '10.00',
                    ]],
                ]],
            ]],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED, (string) $this->client->getResponse()->getContent());
        $form = $this->json();
        self::assertSame('online', $form['status']);
        self::assertSame(FakePaymentProvider::ALIAS, $form['paymentProvider']);
    }

    /**
     * The test kernel enables a second provider for other tests; a site with Mollie alone has exactly one.
     */
    private function onlyTheFakeProvider(): void
    {
        $container = self::getContainer();
        $container->set(PaymentProviderRegistry::class, new PaymentProviderRegistry(new ServiceLocator([
            FakePaymentProvider::ALIAS => static fn (): object => $container->get(FakePaymentProvider::class),
        ])));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function send(string $method, string $uri, array $payload): void
    {
        $this->client->request($method, $uri, server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode($payload, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    private function submitPricedForm(): void
    {
        $crawler = $this->client->request('GET', '/_hive/form/priced');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'hive_flow[only][name]' => 'Ann',
            'hive_flow[only][tshirt]' => '1',
        ]));
    }

    private function onlySubmission(): Submission
    {
        $this->em->clear();
        $submissions = $this->em->getRepository(Submission::class)->findAll();
        self::assertCount(1, $submissions);

        return $submissions[0];
    }

    private function pricedForm(?PaymentSettings $settings): void
    {
        $this->client->disableReboot();
        $hiveForm = new Form('priced');
        $hiveForm->rename('Priced');
        if ($settings !== null) {
            $this->em->persist(new FormPaymentSettings($hiveForm, $settings));
        }
        $hiveForm->changeMailSettings($hiveForm->getMailSettings()->withDisableAdminMails(true));
        $hiveForm->changeMailSettings($hiveForm->getMailSettings()->withDisableCustomerMails(true));
        $step = new Step('only');
        $step->retitle('Only');
        $hiveForm->addStep($step);

        $position = 0;
        foreach ([
            'name' => ['text', []],
            'tshirt' => ['checkbox_with_price', [
                'price' => '12.50',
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
