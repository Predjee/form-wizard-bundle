<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use PHPUnit\Framework\Attributes\DataProvider;
use Yiggle\FormWizardBundle\Commerce\Application\OrderLine\SourceLine;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\FormPaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLine;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\ShopSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\FormWizardBundle\Form\Application\Kind\DefaultFormKind;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\WorkshopCartLineSource;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\WorkshopFormKind;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\WorkshopOptionSource;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Submission\RecordingAvailability;

/**
 * A second form kind, an option source and an order line source together, as a shop bridge uses them: one order
 * with the chosen option and the cart's lines, priced by the bundle and reserved per item (FW-992).
 */
final class ShopExtensionsFunctionalTest extends FunctionalTestCase
{
    public function testTheCartsLinesArePricedStoredAndReservedWithTheChosenOption(): void
    {
        $this->wizard(WorkshopFormKind::KEY);
        $this->cart()->fillWithMaterials();

        $this->post('morning');
        self::assertResponseRedirects();

        $submission = $this->onlySubmission();
        self::assertSame(2500 + 2 * 1500 + 500, $submission->getTotalAmountCents());
        self::assertSame([
            ['Session', 'Morning <b>session</b>', 1, 2500, 2500, TaxCategory::Reduced, null, null],
            ['Workbook', '<b>Printed</b> & bound', 2, 1500, 3000, TaxCategory::Standard, 'line-source:workshop_cart', 'workshop:workbook'],
            ['Parking', null, 1, 500, 500, null, 'line-source:workshop_cart', null],
        ], $this->lines($this->orderOf($submission)));

        $availability = self::getContainer()->get('test.workshop_availability');
        self::assertInstanceOf(RecordingAvailability::class, $availability);
        $placed = ['reserve workshop:morning 1 ' . $submission->getUuid(), 'reserve workshop:workbook 2 ' . $submission->getUuid()];
        // Placed with the submission, renewed from the stored order when its payment starts.
        self::assertSame([...$placed, ...$placed], array_map(static fn (string $call): string => explode(' until ', $call)[0], $availability->calls));
    }

    /**
     * @param \Closure(WorkshopCartLineSource): void $misbehave
     */
    #[DataProvider('misbehavingCarts')]
    public function testAMisbehavingCartAddsNothing(\Closure $misbehave): void
    {
        $this->wizard(WorkshopFormKind::KEY);
        $misbehave($this->cart());
        $this->expectOutputRegex('/Order line source "workshop_cart" .*; it adds no lines to the order/');

        $this->post('morning');
        self::assertResponseRedirects();

        $submission = $this->onlySubmission();
        self::assertSame(2500, $submission->getTotalAmountCents());
        self::assertSame(['Session'], array_column($this->lines($this->orderOf($submission)), 0));
    }

    /**
     * @return iterable<string, array{\Closure(WorkshopCartLineSource): void}>
     */
    public static function misbehavingCarts(): iterable
    {
        yield 'failing' => [
            static fn (WorkshopCartLineSource $cart) => $cart->fail(),
        ];
        yield 'not a line' => [
            static fn (WorkshopCartLineSource $cart) => $cart->fill([
                new SourceLine('Fine', unitCents: 100), [
                    'label' => 'Free money',
                    'unitCents' => -5000,
                ]]),
        ];
        yield 'other currency' => [
            static fn (WorkshopCartLineSource $cart) => $cart->fill([new SourceLine('Dollars', unitCents: 100, currency: 'USD')]),
        ];
    }

    public function testFormsOfAnotherKindGetNoCartLines(): void
    {
        $this->wizard(DefaultFormKind::KEY);
        $this->cart()->fillWithMaterials();

        $this->post('evening');
        self::assertResponseRedirects();

        self::assertSame(['Session'], array_column($this->lines($this->orderOf($this->onlySubmission())), 0));
    }

    private function cart(): WorkshopCartLineSource
    {
        $cart = self::getContainer()->get(WorkshopCartLineSource::class);
        self::assertInstanceOf(WorkshopCartLineSource::class, $cart);

        return $cart;
    }

    /**
     * @return list<array{string, ?string, int, int, int, ?TaxCategory, ?string, ?string}>
     */
    private function lines(Order $order): array
    {
        return array_map(static fn (OrderLine $line): array => [
            $line->getLabel(),
            $line->getDescription(),
            $line->getQuantity(),
            $line->getUnitPriceCents(),
            $line->getGrossCents(),
            $line->getTaxDecision()?->category,
            $line->getSourceKey(),
            $line->getItemReference(),
        ], $order->getLines());
    }

    private function post(string $session): void
    {
        $crawler = $this->client->request('GET', '/_wizard/workshops');
        $form = $crawler->filter('button[name$="[finish]"]')->form();
        $values = $form->getPhpValues();
        self::assertIsArray($values['wizard_flow']);
        self::assertIsArray($values['wizard_flow']['only']);
        $values['wizard_flow']['only'] = [
            ...$values['wizard_flow']['only'],
            'session' => $session,
        ];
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

    private function wizard(string $kind): void
    {
        $this->client->disableReboot();
        $this->em->persist(new ShopSettings());
        $wizard = new WizardForm('workshops');
        $wizard->setTitle('Workshops');
        $wizard->setKind($kind);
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
}
