<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Ordering;

use PHPUnit\Framework\Attributes\DataProvider;
use Yiggle\Hive\Form\Application\Kind\DefaultFormKind;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Ordering\Application\OrderLine\SourceLine;
use Yiggle\Hive\Ordering\Domain\Model\Order;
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
use Yiggle\Hive\Tests\Fixtures\Extension\WorkshopCartLineSource;
use Yiggle\Hive\Tests\Fixtures\Extension\WorkshopFormKind;
use Yiggle\Hive\Tests\Fixtures\Extension\WorkshopOptionSource;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Submission\RecordingAvailability;

/**
 * A second form kind, an option source and an order line source together, as a shop bridge uses them: one order
 * with the chosen option and the cart's lines, priced by the bundle and reserved per item.
 */
final class ShopExtensionsFunctionalTest extends FunctionalTestCase
{
    public function testTheCartsLinesArePricedStoredAndReservedWithTheChosenOption(): void
    {
        $this->hiveForm(WorkshopFormKind::KEY);
        $this->cart()->fillWithMaterials();

        $this->post('morning');
        self::assertResponseRedirects();

        $submission = $this->onlySubmission();
        self::assertSame(2500 + 2 * 1500 + 500, $submission->getTotalAmountMinor());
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
        $this->hiveForm(WorkshopFormKind::KEY);
        $misbehave($this->cart());
        $this->expectLoggedErrors(...array_fill(0, 2, '/^Order line source "workshop_cart" .*; it adds no lines to the order\\.$/'));

        $this->post('morning');
        self::assertResponseRedirects();

        $submission = $this->onlySubmission();
        self::assertSame(2500, $submission->getTotalAmountMinor());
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
                new SourceLine('Fine', unitMinor: 100), [
                    'label' => 'Free money',
                    'unitMinor' => -5000,
                ]]),
        ];
        yield 'other currency' => [
            static fn (WorkshopCartLineSource $cart) => $cart->fill([new SourceLine('Dollars', unitMinor: 100, currency: 'USD')]),
        ];
    }

    public function testFormsOfAnotherKindGetNoCartLines(): void
    {
        $this->hiveForm(DefaultFormKind::KEY);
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
    private function lines(OrderInterface $order): array
    {
        return array_map(static fn (OrderLineInterface $line): array => [
            $line->getLabel(),
            $line->getDescription(),
            $line->getQuantity(),
            $line->getUnitPriceMinor(),
            $line->getGrossMinor(),
            $line->getTaxDecision()?->category,
            $line->getSourceKey(),
            $line->getItemReference(),
        ], $order->getLines());
    }

    private function post(string $session): void
    {
        $crawler = $this->client->request('GET', '/_hive/form/workshops');
        $form = $crawler->filter('button[name$="[finish]"]')->form();
        $values = $form->getPhpValues();
        self::assertIsArray($values['hive_flow']);
        self::assertIsArray($values['hive_flow']['only']);
        $values['hive_flow']['only'] = [
            ...$values['hive_flow']['only'],
            'session' => $session,
        ];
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

    private function hiveForm(string $kind): void
    {
        $this->client->disableReboot();
        $this->em->persist(new ShopSettings());
        $hiveForm = new Form('workshops', $kind);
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
}
