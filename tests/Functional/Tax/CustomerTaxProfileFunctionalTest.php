<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Tax;

use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Ordering\Domain\Model\OrderLineInterface;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;
use Yiggle\Hive\Ordering\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tax\Application\VatNumberRegistryInterface;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;
use Yiggle\Hive\Tax\Domain\Model\VatNumberCheck;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Tax\FakeVatNumberRegistry;

/**
 * Who buys and where decide the VAT of every line, and the order keeps the profile it was decided on; a VAT
 * number is checked for its format and, when the shop asks for it, in the EU VAT register.
 */
final class CustomerTaxProfileFunctionalTest extends FunctionalTestCase
{
    public function testABelgianBusinessWithAVatNumberIsReverseChargedOnEveryLine(): void
    {
        $this->wizard(Buyers::ConsumersAndBusinesses);

        $this->post([
            'country' => 'BE',
            'company' => 'Acme BV',
            'vat' => 'be 0123.456.789',
        ]);

        $order = $this->onlyOrder();
        self::assertSame([
            ['reverse_charge', 0, 'BE', 1800, 0],
            ['reverse_charge', 0, 'BE', 300, 0],
        ], self::taxes($order));
        self::assertSame(2100, $order->getTotal()->cents);
        $customer = $order->getCustomer();
        self::assertSame(['BE', true, 'Acme BV', 'BE0123456789'], [$customer->country, $customer->business, $customer->companyName, $customer->vatNumber]);
        self::assertSame(VatNumberCheck::FormatOnly, $customer->vatNumberCheck);
        self::assertSame([], $this->registry()->lookups);
    }

    public function testAVatNumberInTheWrongFormatStopsTheStep(): void
    {
        $this->wizard(Buyers::ConsumersAndBusinesses);

        $this->post([
            'country' => 'BE',
            'vat' => 'BE123',
        ], accepted: false);

        self::assertSelectorTextContains('body', 'Enter a valid VAT number');
    }

    public function testAVatNumberTheRegisterConfirmsIsReverseCharged(): void
    {
        $this->wizard(Buyers::Businesses, checkVatNumbers: true);
        $this->registry()->registered = ['BE0123456789'];

        $this->post([
            'country' => 'BE',
            'vat' => 'BE0123456789',
        ]);

        $order = $this->onlyOrder();
        self::assertSame('reverse_charge', self::taxes($order)[0][0]);
        self::assertSame(VatNumberCheck::Confirmed, $order->getCustomer()->vatNumberCheck);
    }

    public function testAVatNumberTheRegisterDoesNotKnowStopsTheStep(): void
    {
        $this->wizard(Buyers::Businesses, checkVatNumbers: true);

        $this->post([
            'country' => 'BE',
            'vat' => 'BE0123456789',
        ], accepted: false);

        self::assertSelectorTextContains('body', 'not known in the EU VAT register');
    }

    public function testWhileTheRegisterIsDownTheOrderGoesThroughWithVatAndIsMarkedToBeChecked(): void
    {
        $this->wizard(Buyers::Businesses, checkVatNumbers: true);
        $this->registry()->down = true;

        $this->post([
            'country' => 'BE',
            'vat' => 'BE0123456789',
        ]);

        $order = $this->onlyOrder();
        self::assertSame([
            ['destination', 210000, 'BE', 2178, 378],
            ['destination', 120000, 'BE', 336, 36],
        ], self::taxes($order));
        self::assertSame('BE0123456789', $order->getCustomer()->vatNumber);
        self::assertTrue($order->getCustomer()->isVatNumberPending());
    }

    public function testABelgianConsumerPaysTheBelgianRates(): void
    {
        $this->wizard(Buyers::ConsumersAndBusinesses);

        $this->post([
            'country' => 'BE',
        ]);

        $order = $this->onlyOrder();
        self::assertSame([
            ['destination', 210000, 'BE', 2178, 378],
            ['destination', 120000, 'BE', 336, 36],
        ], self::taxes($order));
        $customer = $order->getCustomer();
        self::assertSame(['BE', false, null, null], [$customer->country, $customer->business, $customer->companyName, $customer->vatNumber]);
    }

    public function testAFormForConsumersIgnoresAVatNumber(): void
    {
        $this->wizard(Buyers::Consumers);

        $this->post([
            'country' => 'BE',
            'company' => 'Acme BV',
            'vat' => 'BE0123456789',
        ]);

        $order = $this->onlyOrder();
        self::assertSame('destination', self::taxes($order)[0][0]);
        self::assertFalse($order->getCustomer()->business);
        self::assertNull($order->getCustomer()->vatNumber);
    }

    /**
     * Admission to an event in the seller's country: Dutch VAT for a Belgian business with a VAT number and for a
     * consumer abroad alike, never reverse charged.
     */
    public function testATicketFormChargesTheSellersVatToABusinessAbroad(): void
    {
        $this->wizard(Buyers::ConsumersAndBusinesses, supplyKind: SupplyKind::Admission);

        $this->post([
            'country' => 'BE',
            'company' => 'Acme BV',
            'vat' => 'BE0123456789',
        ]);

        $order = $this->onlyOrder();
        self::assertSame([
            ['origin', 210000, 'NL', 2178, 378],
            ['origin', 90000, 'NL', 327, 27],
        ], self::taxes($order));
        self::assertSame(SupplyKind::Admission, $order->getLines()[0]->getTaxDecision()?->supplyKind);
        self::assertSame('BE0123456789', $order->getCustomer()->vatNumber);
    }

    /**
     * @return list<array{string|null, int|null, string|null, int, int}>
     */
    private static function taxes(OrderInterface $order): array
    {
        return array_map(static function (OrderLineInterface $line): array {
            $tax = $line->getTaxDecision();

            return [$tax?->scheme->value, $tax?->ratePpm, $tax?->jurisdiction->code(), $line->getGrossCents(), $line->getTaxCents()];
        }, $order->getLines());
    }

    /**
     * @param array<string, string> $answers
     */
    private function post(array $answers, bool $accepted = true): void
    {
        $crawler = $this->client->request('GET', '/_wizard/tickets');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('button[name$="[finish]"]')->form();
        $values = $form->getPhpValues();
        self::assertIsArray($values['wizard_flow']);
        self::assertIsArray($values['wizard_flow']['only']);
        $values['wizard_flow']['only'] = [
            ...$values['wizard_flow']['only'],
            'ticket' => 'day',
            'drink' => 'coffee',
            ...$answers,
        ];
        $this->client->request('POST', $form->getUri(), $values);
        if ($accepted) {
            self::assertResponseRedirects();

            return;
        }
        self::assertFalse($this->client->getResponse()->isRedirect());
        $this->em->clear();
        self::assertSame([], $this->em->getRepository(Order::class)->findAll());
    }

    private function registry(): FakeVatNumberRegistry
    {
        $registry = self::getContainer()->get(VatNumberRegistryInterface::class);
        self::assertInstanceOf(FakeVatNumberRegistry::class, $registry);

        return $registry;
    }

    private function onlyOrder(): OrderInterface
    {
        $this->em->clear();
        $submissions = $this->em->getRepository(Submission::class)->findAll();
        self::assertCount(1, $submissions);
        $orders = self::getContainer()->get(OrderRepositoryInterface::class);
        self::assertInstanceOf(OrderRepositoryInterface::class, $orders);
        $order = $orders->findBySubmission($submissions[0]);
        self::assertNotNull($order);

        return $order;
    }

    /**
     * Products sent by a seller above the EU threshold unless a test says otherwise: the sale where the customer's
     * country and VAT number decide the VAT.
     */
    private function wizard(Buyers $buyers, bool $checkVatNumbers = false, SupplyKind $supplyKind = SupplyKind::GoodsSent): void
    {
        $this->client->disableReboot();
        $shop = new ShopSettings();
        $shop->changeVatNumberCheck($checkVatNumbers);
        $shop->changeEuThreshold(true);
        $this->em->persist($shop);
        $wizard = new Form('tickets');
        $wizard->rename('Tickets');
        $settings = new PaymentSettings(paymentMode: PaymentMode::Online, paymentProvider: FakePaymentProvider::ALIAS)
            ->withBuyers($buyers)
            ->withSalesRegion(SalesRegion::EuropeanUnion)
            ->withSupplyKind($supplyKind);
        $this->em->persist(new FormPaymentSettings($wizard, $settings));
        $wizard->changeMailSettings($wizard->getMailSettings()->withDisableAdminMails(true)->withDisableCustomerMails(true)->withFromEmail('shop@example.test'));
        $step = new Step('only');
        $step->retitle('Only');
        $wizard->addStep($step);

        $position = 0;
        foreach ([
            'ticket' => [CoreFieldType::CHOICE_WITH_PRICE, self::priced('day', '18.00', 'standard')],
            'drink' => [CoreFieldType::CHOICE_WITH_PRICE, self::priced('coffee', '3.00', 'reduced')],
            'country' => [CoreFieldType::COUNTRY, [
                'role' => FieldRole::BillingCountry->value,
            ]],
            'company' => [CoreFieldType::TEXT, [
                'role' => FieldRole::CompanyName->value,
            ]],
            'vat' => [CoreFieldType::TEXT, [
                'role' => FieldRole::VatNumber->value,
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

        $this->em->persist($wizard);
        $this->em->flush();
    }

    /**
     * @return array<string, mixed>
     */
    private static function priced(string $value, string $price, string $vatRate): array
    {
        return [
            'vatRate' => $vatRate,
            'pricesExcludeVat' => true,
            'options' => [[
                'value' => $value,
                'label' => ucfirst($value),
                'price' => $price,
            ]],
        ];
    }
}
