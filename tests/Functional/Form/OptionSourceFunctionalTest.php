<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Form;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\FormPaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLine;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\ShopSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\WorkshopOptionSource;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Submission\RecordingAvailability;

/**
 * A choice-with-price field takes its options, prices, tax categories and items from an option source; the
 * options are never stored and a posted price or option counts for nothing (FW-992).
 */
final class OptionSourceFunctionalTest extends FunctionalTestCase
{
    public function testTheSourcesOptionsAreChargedTaxedAndReserved(): void
    {
        $this->wizard();

        $page = $this->client->request('GET', '/_wizard/workshops');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('<b>session</b>', (string) $this->client->getResponse()->getContent());
        self::assertSame(['', 'morning', 'evening'], $page->filter('select[name$="[session]"] option')->extract(['value']));

        $this->post([
            'session' => 'morning',
        ]);
        self::assertResponseRedirects();

        $submission = $this->onlySubmission();
        $order = $this->orderOf($submission);
        self::assertSame(2500, $submission->getTotalAmountCents());
        self::assertSame([['Session', 'Morning <b>session</b>', 'morning', 1, 2500, TaxCategory::Reduced]], array_map(static fn (OrderLine $line): array => [
            $line->getLabel(),
            $line->getDescription(),
            $line->getSourceOption(),
            $line->getQuantity(),
            $line->getGrossCents(),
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
        $this->wizard();

        $this->post([
            'session' => 'lobster',
        ]);

        self::assertResponseStatusCodeSame(422);
        $this->em->clear();
        self::assertSame([], $this->em->getRepository(WizardSubmission::class)->findAll());
    }

    public function testTheAdminShowsTheSourcesOptionsAndNeverStoresThem(): void
    {
        $this->client->disableReboot();
        $this->send('POST', '/admin/api/fw/forms', [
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

        $this->send('PUT', '/admin/api/fw/forms/' . $form['id'], $form);
        self::assertResponseIsSuccessful();
        $field = $this->json()['steps'][0]['fields'][0];
        self::assertSame(['morning', 'evening'], array_column($field['options'], 'value'));
        self::assertSame(['25.00', '30.00'], array_column($field['options'], 'price'));

        $this->em->clear();
        $stored = $this->em->getConnection()->fetchOne('SELECT config FROM fw_fields WHERE name = ?', ['session']);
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
        $crawler = $this->client->request('GET', '/_wizard/workshops');
        $form = $crawler->filter('button[name$="[finish]"]')->form();
        $values = $form->getPhpValues();
        self::assertIsArray($values['wizard_flow']);
        self::assertIsArray($values['wizard_flow']['only']);
        $values['wizard_flow']['only'] = [...$values['wizard_flow']['only'], ...$answers];
        $this->client->request('POST', $form->getUri(), $values);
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

    private function wizard(): void
    {
        $this->client->disableReboot();
        $this->em->persist(new ShopSettings());
        $wizard = new WizardForm('workshops');
        $wizard->setTitle('Workshops');
        $this->em->persist(new FormPaymentSettings($wizard, new PaymentSettings(paymentMode: PaymentMode::Required, paymentProvider: FakePaymentProvider::ALIAS)));
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableAdminMails(true)->withDisableCustomerMails(true)->withFromEmail('shop@example.test'));
        $step = new WizardStep('only');
        $step->setTitle('Only');
        $wizard->addStep($step);

        $field = new WizardField('session-field');
        $field->setName('session');
        $field->setLabel('Session');
        $field->setType(CoreFieldType::CHOICE_WITH_PRICE);
        $field->setConfig([
            'optionSource' => WorkshopOptionSource::KEY,
            'vatRate' => TaxCategory::Standard->value,
        ]);
        $step->addStepField(new WizardStepField($step, $field));
        $this->em->persist($field);
        $this->em->persist($wizard);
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
