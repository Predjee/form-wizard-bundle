<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Tax\Application;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Tax\Application\CustomerTaxProfileReader;
use Yiggle\Hive\Tax\Application\Regime\EuVat\EuVatRegime;
use Yiggle\Hive\Tax\Application\Regime\OwnRates\OwnRatesRegime;
use Yiggle\Hive\Tax\Application\Regime\TaxQuoter;
use Yiggle\Hive\Tax\Application\Regime\TaxRegimeRegistry;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;
use Yiggle\Hive\Tax\Domain\Model\TaxIdCheck;
use Yiggle\Hive\Tests\Support\Tax\FixedSellerTaxProfile;

final class CustomerTaxProfileReaderTest extends TestCase
{
    public function testACustomerAbroadIsReadWithStateAndPostalCode(): void
    {
        $customer = $this->read('NL', SalesRegion::Abroad, [
            'country' => 'US',
            'region' => ' ny ',
            'postal' => '10001',
        ]);

        self::assertSame(['US', 'NY', '10001'], [$customer->address()?->country, $customer->address()?->subdivision, $customer->address()?->postalCode]);
    }

    public function testAnswersAboutAbroadCountOnlyWhenTheFormSellsAbroad(): void
    {
        $customer = $this->read('NL', SalesRegion::HomeCountry, [
            'country' => 'US',
            'region' => 'NY',
        ]);
        self::assertNull($customer->address());

        $customer = $this->read('NL', SalesRegion::Abroad, [
            'country' => 'XX',
            'region' => 'NY',
        ]);
        self::assertNull($customer->address());
    }

    public function testTheSellersRegimeReadsTheTaxId(): void
    {
        $eu = $this->read('NL', SalesRegion::Abroad, [
            'country' => 'BE',
            'tax' => 'be 0123.456.789',
        ], Buyers::Businesses);
        self::assertSame(['BE0123456789', TaxIdCheck::FormatOnly], [$eu->taxId, $eu->taxIdCheck]);

        $unknownInEu = $this->read('NL', SalesRegion::Abroad, [
            'tax' => '12-3456789',
        ], Buyers::Businesses);
        self::assertSame([null, TaxIdCheck::NotGiven], [$unknownInEu->taxId, $unknownInEu->taxIdCheck]);

        $ownRates = $this->read('US', SalesRegion::Abroad, [
            'tax' => '12-3456789',
        ], Buyers::ConsumersAndBusinesses);
        self::assertSame([true, '12-3456789', TaxIdCheck::FormatOnly], [$ownRates->business, $ownRates->taxId, $ownRates->taxIdCheck]);
    }

    /**
     * @param array<string, string> $answers
     */
    private function read(string $seller, SalesRegion $region, array $answers, Buyers $buyers = Buyers::Consumers): \Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile
    {
        $form = new Form('form');
        $step = new Step('step');
        $form->addStep($step);
        foreach ([
            'country' => [CoreFieldType::COUNTRY, FieldRole::BillingCountry],
            'region' => ['text', FieldRole::BillingRegion],
            'postal' => ['text', FieldRole::BillingPostalCode],
            'tax' => ['text', FieldRole::TaxId],
        ] as $name => [$type, $role]) {
            $field = new Field($name);
            $field->rename($name);
            $field->changeType($type);
            $field->configure([
                'role' => $role->value,
            ]);
            $step->addStepField(new StepField($step, $field));
        }
        $taxes = new TaxQuoter(new TaxRegimeRegistry([new EuVatRegime(), new OwnRatesRegime()]), new FixedSellerTaxProfile($seller));
        $settings = new PaymentSettings()->withBuyers($buyers)->withSalesRegion($region)->withSupplyKind(SupplyKind::Service);

        return new CustomerTaxProfileReader($taxes)->read($form, $settings, [
            'step' => $answers,
        ]);
    }
}
