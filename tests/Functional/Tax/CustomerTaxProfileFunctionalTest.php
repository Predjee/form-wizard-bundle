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
use Yiggle\Hive\Tax\Application\Regime\EuVat\VatNumberRegistryInterface;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;
use Yiggle\Hive\Tax\Domain\Model\TaxIdCheck;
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
        $this->hiveForm(Buyers::ConsumersAndBusinesses);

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
        self::assertSame(2100, $order->getTotal()->minor);
        $customer = $order->getCustomer();
        self::assertSame(['BE', true, 'Acme BV', 'BE0123456789'], [$customer->country, $customer->business, $customer->companyName, $customer->taxId]);
        self::assertSame(TaxIdCheck::FormatOnly, $customer->taxIdCheck);
        self::assertSame([], $this->registry()->lookups);
    }

    public function testAVatNumberInTheWrongFormatStopsTheStep(): void
    {
        $this->hiveForm(Buyers::ConsumersAndBusinesses);

        $this->post([
            'country' => 'BE',
            'vat' => 'BE123',
        ], accepted: false);

        self::assertSelectorTextContains('body', 'Enter a valid tax number');
    }

    public function testAVatNumberTheRegisterConfirmsIsReverseCharged(): void
    {
        $this->hiveForm(Buyers::Businesses, checkVatNumbers: true);
        $this->registry()->registered = ['BE0123456789'];

        $this->post([
            'country' => 'BE',
            'vat' => 'BE0123456789',
        ]);

        $order = $this->onlyOrder();
        self::assertSame('reverse_charge', self::taxes($order)[0][0]);
        self::assertSame(TaxIdCheck::Verified, $order->getCustomer()->taxIdCheck);
    }

    public function testAVatNumberTheRegisterDoesNotKnowStopsTheStep(): void
    {
        $this->hiveForm(Buyers::Businesses, checkVatNumbers: true);

        $this->post([
            'country' => 'BE',
            'vat' => 'BE0123456789',
        ], accepted: false);

        self::assertSelectorTextContains('body', 'not known in the EU VAT register');
    }

    public function testWhileTheRegisterIsDownTheOrderGoesThroughWithVatAndIsMarkedToBeChecked(): void
    {
        $this->hiveForm(Buyers::Businesses, checkVatNumbers: true);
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
        self::assertSame('BE0123456789', $order->getCustomer()->taxId);
        self::assertTrue($order->getCustomer()->isTaxIdCheckPending());
    }

    public function testABelgianConsumerPaysTheBelgianRates(): void
    {
        $this->hiveForm(Buyers::ConsumersAndBusinesses);

        $this->post([
            'country' => 'BE',
        ]);

        $order = $this->onlyOrder();
        self::assertSame([
            ['destination', 210000, 'BE', 2178, 378],
            ['destination', 120000, 'BE', 336, 36],
        ], self::taxes($order));
        $customer = $order->getCustomer();
        self::assertSame(['BE', false, null, null], [$customer->country, $customer->business, $customer->companyName, $customer->taxId]);
    }

    public function testAFormForConsumersIgnoresAVatNumber(): void
    {
        $this->hiveForm(Buyers::Consumers);

        $this->post([
            'country' => 'BE',
            'company' => 'Acme BV',
            'vat' => 'BE0123456789',
        ]);

        $order = $this->onlyOrder();
        self::assertSame('destination', self::taxes($order)[0][0]);
        self::assertFalse($order->getCustomer()->business);
        self::assertNull($order->getCustomer()->taxId);
    }

    /**
     * Admission to an event in the seller's country: Dutch VAT for a Belgian business with a VAT number and for a
     * consumer abroad alike, never reverse charged.
     */
    public function testATicketFormChargesTheSellersVatToABusinessAbroad(): void
    {
        $this->hiveForm(Buyers::ConsumersAndBusinesses, supplyKind: SupplyKind::Admission);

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
        self::assertSame('BE0123456789', $order->getCustomer()->taxId);
    }

    /**
     * @return list<array{string|null, int|null, string|null, int, int}>
     */
    private static function taxes(OrderInterface $order): array
    {
        return array_map(static function (OrderLineInterface $line): array {
            $tax = $line->getTaxDecision();

            return [$tax?->scheme->value, $tax?->ratePpm, $tax?->jurisdiction->code(), $line->getGrossMinor(), $line->getTaxMinor()];
        }, $order->getLines());
    }

    /**
     * @param array<string, string> $answers
     */
    private function post(array $answers, bool $accepted = true): void
    {
        $crawler = $this->client->request('GET', '/_hive/form/tickets');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('button[name$="[finish]"]')->form();
        $values = $form->getPhpValues();
        self::assertIsArray($values['hive_flow']);
        self::assertIsArray($values['hive_flow']['only']);
        $values['hive_flow']['only'] = [
            ...$values['hive_flow']['only'],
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
    public function testTheReceiptPreviewShowsAConsumerTheTaxIncludedInTheTotal(): void
    {
        $this->hiveForm(Buyers::ConsumersAndBusinesses);

        $receipt = $this->preview([
            'country' => 'BE',
        ]);

        self::assertStringContainsString('Including €3.78 VAT (21%, Belgium)', $receipt);
        self::assertStringNotContainsString('Subtotal excl.', $receipt);
    }

    public function testTheReceiptPreviewShowsABusinessTheSubtotalExcludingTax(): void
    {
        $this->hiveForm(Buyers::ConsumersAndBusinesses);

        $receipt = $this->preview([
            'country' => 'BE',
            'company' => 'Acme BV',
        ]);

        self::assertStringContainsString('Subtotal excl. VAT', $receipt);
        self::assertStringNotContainsString('Including', $receipt);
    }

    /**
     * @param array<string, string> $answers
     */
    private function preview(array $answers): string
    {
        $this->client->request('GET', '/_hive/form/tickets');
        self::assertResponseIsSuccessful();
        $this->client->request('POST', '/_hive/receipt-preview/tickets', [
            'hive_flow' => [
                'only' => [
                    'ticket' => 'day',
                    'drink' => 'coffee',
                    ...$answers,
                ],
            ],
        ]);
        self::assertResponseIsSuccessful();

        return html_entity_decode(strip_tags((string) $this->client->getResponse()->getContent()));
    }

    public function testASellerOutsideTaxChargesTheEnteredPricesAndNeverChecksAVatNumber(): void
    {
        $this->hiveForm(Buyers::ConsumersAndBusinesses, checkVatNumbers: true, chargesTax: false);

        $receipt = $this->preview([
            'country' => 'BE',
            'company' => 'Acme BV',
            'vat' => 'not a VAT number',
        ]);
        self::assertStringNotContainsString('VAT', $receipt);
        self::assertStringContainsString('€21.00', $receipt);

        $this->post([
            'country' => 'BE',
            'company' => 'Acme BV',
            'vat' => 'not a VAT number',
        ]);

        $order = $this->onlyOrder();
        self::assertSame([[null, null, null, 1800, 0], [null, null, null, 300, 0]], self::taxes($order));
        self::assertSame(2100, $order->getTotal()->minor);
        self::assertSame([null, 'Acme BV'], [$order->getCustomer()->taxId, $order->getCustomer()->companyName]);
    }

    private function hiveForm(Buyers $buyers, bool $checkVatNumbers = false, SupplyKind $supplyKind = SupplyKind::GoodsSent, bool $chargesTax = true): void
    {
        $this->client->disableReboot();
        $shop = new ShopSettings();
        $shop->changeVatNumberCheck($checkVatNumbers);
        $shop->changeTaxStatus($chargesTax);
        $shop->changeEuThreshold(true);
        $this->em->persist($shop);
        $hiveForm = new Form('tickets');
        $hiveForm->rename('Tickets');
        $settings = new PaymentSettings(paymentMode: PaymentMode::Online, paymentProvider: FakePaymentProvider::ALIAS)
            ->withOwnCustomers($buyers, SalesRegion::Abroad);
        $this->em->persist(new FormPaymentSettings($hiveForm, $settings));
        $hiveForm->changeMailSettings($hiveForm->getMailSettings()->withDisableAdminMails(true)->withDisableCustomerMails(true)->withFromEmail('shop@example.test'));
        $step = new Step('only');
        $step->retitle('Only');
        $hiveForm->addStep($step);

        $position = 0;
        foreach ([
            'ticket' => [CoreFieldType::CHOICE_WITH_PRICE, self::priced('day', '18.00', 'standard', $supplyKind)],
            'drink' => [CoreFieldType::CHOICE_WITH_PRICE, self::priced('coffee', '3.00', 'reduced', $supplyKind)],
            'country' => [CoreFieldType::COUNTRY, [
                'role' => FieldRole::BillingCountry->value,
            ]],
            'company' => [CoreFieldType::TEXT, [
                'role' => FieldRole::CompanyName->value,
            ]],
            'vat' => [CoreFieldType::TEXT, [
                'role' => FieldRole::TaxId->value,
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

    /**
     * @return array<string, mixed>
     */
    private static function priced(string $value, string $price, string $taxCategory, SupplyKind $supplyKind): array
    {
        return [
            'taxCategory' => $taxCategory,
            SupplyKind::CONFIG_KEY => $supplyKind->value,
            'pricesExcludeTax' => true,
            'options' => [[
                'value' => $value,
                'label' => ucfirst($value),
                'price' => $price,
            ]],
        ];
    }
}
