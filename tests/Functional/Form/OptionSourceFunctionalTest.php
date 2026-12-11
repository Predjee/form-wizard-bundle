<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Form;

use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Ordering\Domain\Model\OrderLineInterface;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;
use Yiggle\Hive\Ordering\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Fixtures\Extension\WorkshopOptionSource;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Submission\RecordingAvailability;

/**
 * A choice-with-price field takes its options, prices, tax categories and items from an option source; the
 * options are never stored and a posted price or option counts for nothing.
 */
final class OptionSourceFunctionalTest extends FunctionalTestCase
{
    public function testTheSourcesOptionsAreChargedTaxedAndReserved(): void
    {
        $this->hiveForm();

        $page = $this->client->request('GET', '/_hive/form/workshops');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('<b>session</b>', (string) $this->client->getResponse()->getContent());
        self::assertSame(['', 'morning', 'evening'], $page->filter('select[name$="[session]"] option')->extract(['value']));

        $this->post([
            'session' => 'morning',
        ]);
        self::assertResponseRedirects();

        $submission = $this->onlySubmission();
        $order = $this->orderOf($submission);
        self::assertSame(2500, $submission->getTotalAmountMinor());
        self::assertSame([['Session', 'Morning <b>session</b>', 'morning', 1, 2500, TaxCategory::Reduced]], array_map(static fn (OrderLineInterface $line): array => [
            $line->getLabel(),
            $line->getDescription(),
            $line->getSourceOption(),
            $line->getQuantity(),
            $line->getGrossMinor(),
            $line->getTaxDecision()?->category,
        ], $order->getLines()));

        $availability = self::getContainer()->get('test.workshop_availability');
        self::assertInstanceOf(RecordingAvailability::class, $availability);
        // Placed with the submission, renewed when its payment starts.
        self::assertSame(
            array_fill(0, 2, 'reserve workshop:morning 1 ' . $submission->getUuid()),
            array_map(static fn (string $call): string => explode(' until ', $call)[0], $availability->calls),
        );
    }

    public function testAnOptionTheSourceDoesNotOfferIsRefused(): void
    {
        $this->hiveForm();

        $this->post([
            'session' => 'lobster',
        ]);

        self::assertResponseStatusCodeSame(422);
        $this->em->clear();
        self::assertSame([], $this->em->getRepository(Submission::class)->findAll());
    }

    public function testTheAdminShowsTheSourcesOptionsAndNeverStoresThem(): void
    {
        $this->client->disableReboot();
        $this->send('POST', '/admin/api/hive/forms', [
            'title' => 'Workshops',
        ]);
        $form = $this->json();
        $form['steps'] = [[
            'title' => 'Only',
            'fields' => [[
                'type' => CoreFieldType::CHOICE_WITH_PRICE,
                'name' => 'session',
                'label' => 'Session',
                'optionSource' => WorkshopOptionSource::KEY,
                'options' => [[
                    'type' => 'option',
                    'value' => 'free',
                    'label' => 'Free',
                    'price' => '0',
                ]],
            ]],
        ]];

        $this->send('PUT', '/admin/api/hive/forms/' . $form['id'], $form);
        self::assertResponseIsSuccessful();
        $field = $this->json()['steps'][0]['fields'][0];
        self::assertSame(['morning', 'evening'], array_column($field['options'], 'value'));
        self::assertSame(['25.00', '30.00'], array_column($field['options'], 'price'));

        $this->em->clear();
        $stored = $this->em->getConnection()->fetchOne('SELECT config FROM hive_fields WHERE name = ?', ['session']);
        self::assertIsString($stored);
        self::assertSame([
            'optionSource' => WorkshopOptionSource::KEY,
        ], array_intersect_key(json_decode($stored, true, flags: \JSON_THROW_ON_ERROR), [
            'optionSource' => true,
            'options' => true,
        ]));
    }

    /**
     * @param array<string, string> $answers
     */
    private function post(array $answers): void
    {
        $crawler = $this->client->request('GET', '/_hive/form/workshops');
        $form = $crawler->filter('button[name$="[finish]"]')->form();
        $values = $form->getPhpValues();
        self::assertIsArray($values['hive_flow']);
        self::assertIsArray($values['hive_flow']['only']);
        $values['hive_flow']['only'] = [...$values['hive_flow']['only'], ...$answers];
        $this->client->request('POST', $form->getUri(), $values);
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

    private function hiveForm(): void
    {
        $this->client->disableReboot();
        $this->em->persist(new ShopSettings());
        $hiveForm = new Form('workshops');
        $hiveForm->rename('Workshops');
        $this->em->persist(new FormPaymentSettings($hiveForm, new PaymentSettings(paymentMode: PaymentMode::Online, paymentProvider: FakePaymentProvider::ALIAS)));
        $hiveForm->changeMailSettings($hiveForm->getMailSettings()->withDisableAdminMails(true)->withDisableCustomerMails(true)->withFromEmail('shop@example.test'));
        $step = new Step('only');
        $step->retitle('Only');
        $hiveForm->addStep($step);

        $field = new Field('session-field');
        $field->rename('session');
        $field->relabel('Session');
        $field->changeType(CoreFieldType::CHOICE_WITH_PRICE);
        $field->configure([
            'optionSource' => WorkshopOptionSource::KEY,
            'taxCategory' => TaxCategory::Standard->value,
        ]);
        $step->addStepField(new StepField($step, $field));
        $this->em->persist($field);
        $this->em->persist($hiveForm);
        $this->em->flush();
        // Forms are read fresh, as on a real request, so the source fills the options.
        $this->em->clear();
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
}
