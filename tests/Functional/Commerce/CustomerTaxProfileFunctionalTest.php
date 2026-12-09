<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Commerce;

use Yiggle\Hive\Commerce\Application\Tax\VatNumberRegistryInterface;
use Yiggle\Hive\Commerce\Domain\Model\Buyers;
use Yiggle\Hive\Commerce\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Commerce\Domain\Model\Order;
use Yiggle\Hive\Commerce\Domain\Model\OrderLine;
use Yiggle\Hive\Commerce\Domain\Model\PaymentMode;
use Yiggle\Hive\Commerce\Domain\Model\PaymentSettings;
use Yiggle\Hive\Commerce\Domain\Model\SalesRegion;
use Yiggle\Hive\Commerce\Domain\Model\ShopSettings;
use Yiggle\Hive\Commerce\Domain\Model\VatNumberCheck;
use Yiggle\Hive\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Commerce\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Commerce\FakeVatNumberRegistry;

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
            ['other_eu_country', 2100, 'BE', 2178, 378],
            ['other_eu_country', 1200, 'BE', 336, 36],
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
            ['other_eu_country', 2100, 'BE', 2178, 378],
            ['other_eu_country', 1200, 'BE', 336, 36],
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
        self::assertSame('other_eu_country', self::taxes($order)[0][0]);
        self::assertFalse($order->getCustomer()->business);
        self::assertNull($order->getCustomer()->vatNumber);
    }

    /**
     * Admission to an event in the seller's country: Dutch VAT for a Belgian business with a VAT number and for a
     * consumer abroad alike, never reverse charged (ADR 027).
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
            ['domestic', 2100, 'NL', 2178, 378],
            ['domestic', 900, 'NL', 327, 27],
        ], self::taxes($order));
        self::assertSame(SupplyKind::Admission, $order->getLines()[0]->getTaxDecision()?->supplyKind);
        self::assertSame('BE0123456789', $order->getCustomer()->vatNumber);
    }

    /**
     * @return list<array{string|null, int|null, string|null, int, int}>
     */
    private static function taxes(Order $order): array
    {
        return array_map(static function (OrderLine $line): array {
            $tax = $line->getTaxDecision();

            return [$tax?->scheme->value, $tax?->rateBasisPoints, $tax?->country, $line->getGrossCents(), $line->getTaxCents()];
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

    private function onlyOrder(): Order
    {
        $this->em->clear();
        $submissions = $this->em->getRepository(WizardSubmission::class)->findAll();
        self::assertCount(1, $submissions);
        $orders = self::getContainer()->get(OrderRepositoryInterface::class);
        self::assertInstanceOf(OrderRepositoryInterface::class, $orders);
        $order = $orders->findBySubmission($submissions[0]);
        self::assertNotNull($order);

        return $order;
    }

    /**
     * Products sent by a seller above the EU threshold unless a test says otherwise: the sale where the customer's
     * country and VAT number decide the VAT (ADR 027).
     */
    private function wizard(Buyers $buyers, bool $checkVatNumbers = false, SupplyKind $supplyKind = SupplyKind::GoodsSent): void
    {
        $this->client->disableReboot();
        $shop = new ShopSettings();
        $shop->changeVatNumberCheck($checkVatNumbers);
        $shop->changeEuThreshold(true);
        $this->em->persist($shop);
        $wizard = new WizardForm('tickets');
        $wizard->setTitle('Tickets');
        $settings = new PaymentSettings(paymentMode: PaymentMode::Online, paymentProvider: FakePaymentProvider::ALIAS)
            ->withBuyers($buyers)
            ->withSalesRegion(SalesRegion::EuropeanUnion)
            ->withSupplyKind($supplyKind);
        $this->em->persist(new FormPaymentSettings($wizard, $settings));
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableAdminMails(true)->withDisableCustomerMails(true)->withFromEmail('shop@example.test'));
        $step = new WizardStep('only');
        $step->setTitle('Only');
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
