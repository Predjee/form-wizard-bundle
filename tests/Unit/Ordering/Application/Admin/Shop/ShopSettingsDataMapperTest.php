<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Ordering\Application\Admin\Shop;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Ordering\Application\Admin\Shop\InvalidShopSettings;
use Yiggle\Hive\Ordering\Application\Admin\Shop\ShopSettingsDataMapper;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;

final class ShopSettingsDataMapperTest extends TestCase
{
    public function testWhatTheAdministratorEntersIsStoredAndReadBack(): void
    {
        $settings = new ShopSettings();
        $mapper = new ShopSettingsDataMapper();

        $mapper->apply($settings, [
            'companyName' => '  Wandelclub  ',
            'address' => 'Dorpsstraat 1',
            'postalCode' => '7891 AB',
            'city' => 'Klazienaveen',
            'country' => 'NL',
            'taxNumber' => 'NL 8191.97.009.B01',
            'chamberOfCommerceNumber' => '40123456',
            'iban' => 'nl91 abna 0417 1643 00',
            'invoiceEmail' => 'boekhouding@example.org',
            'paymentTermDays' => '30',
            'taxStatus' => ShopSettingsDataMapper::TAX_CHARGED,
            'checkVatNumbers' => true,
            'euThreshold' => ShopSettingsDataMapper::ABOVE_THRESHOLD,
            'vatRegistrations' => ['GB', 'CH', 'GB'],
        ]);

        $read = $mapper->read($settings);
        self::assertSame('Wandelclub', $read['companyName']);
        self::assertSame('NL', $read['country']);
        self::assertSame('NL819197009B01', $read['taxNumber']);
        self::assertSame('NL91ABNA0417164300', $settings->getIban()?->value);
        self::assertSame(30, $read['paymentTermDays']);
        self::assertSame(ShopSettingsDataMapper::TAX_CHARGED, $read['taxStatus']);
        self::assertTrue($settings->checksVatNumbers());
        self::assertTrue($settings->isAboveEuThreshold());
        self::assertSame(['CH', 'GB'], $read['vatRegistrations']);
        self::assertNull($read['electronicAddress']);
        self::assertSame('0106:40123456', $settings->getElectronicAddress()?->toString());
    }

    public function testAGivenPeppolIdIsStoredAndEmptiedAgain(): void
    {
        $settings = new ShopSettings();
        $mapper = new ShopSettingsDataMapper();

        $mapper->apply($settings, [
            'electronicAddress' => ' 0190 : 00000099999999990001 ',
        ]);
        self::assertSame('0190:00000099999999990001', $mapper->read($settings)['electronicAddress']);

        $mapper->apply($settings, [
            'electronicAddress' => '',
        ]);
        self::assertNull($mapper->read($settings)['electronicAddress']);
    }

    public function testASellerOutsideTheEuKeepsTheirStateAndTaxNumberAsWritten(): void
    {
        $settings = new ShopSettings();
        $mapper = new ShopSettingsDataMapper();

        $mapper->apply($settings, [
            'country' => 'US',
            'subdivision' => 'ca',
            'taxNumber' => '12-3456789',
        ]);

        self::assertSame('US-CA', $settings->getJurisdiction()->code());
        self::assertSame('12-3456789', $mapper->read($settings)['taxNumber']);

        $mapper->apply($settings, [
            'country' => 'NL',
            'subdivision' => null,
            'taxNumber' => null,
        ]);
        self::assertSame('NL', $settings->getJurisdiction()->code());
    }

    public function testNoVatRegistrationsOutsideTheEuIsAnEmptyList(): void
    {
        $settings = new ShopSettings();
        $mapper = new ShopSettingsDataMapper();
        $mapper->apply($settings, [
            'vatRegistrations' => ['NO'],
        ]);

        $mapper->apply($settings, [
            'vatRegistrations' => null,
        ]);

        self::assertSame([], $mapper->read($settings)['vatRegistrations']);
        self::assertNull($settings->values()['vatRegistrationsOutsideEu']);
    }

    public function testAMissingKeyKeepsWhatIsStored(): void
    {
        $settings = new ShopSettings();
        $mapper = new ShopSettingsDataMapper();
        $mapper->apply($settings, [
            'country' => 'BE',
            'invoiceEmail' => 'facturen@example.be',
            'euThreshold' => ShopSettingsDataMapper::BELOW_THRESHOLD,
        ]);

        $mapper->apply($settings, [
            'city' => 'Gent',
            'euThreshold' => null,
        ]);

        self::assertSame('BE', $settings->getCountry());
        self::assertSame('facturen@example.be', $settings->getInvoiceEmail());
        self::assertTrue($settings->hasAnsweredEuThreshold(), 'Leaving the threshold empty keeps the earlier answer.');
        self::assertFalse($settings->isAboveEuThreshold());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refused(): iterable
    {
        yield 'a Peppol ID without its scheme' => [[
            'electronicAddress' => '12345678',
        ], 'electronicAddress'];
        yield 'a country that does not exist' => [[
            'country' => 'XX',
        ], 'country'];
        yield 'a subdivision that is no code' => [[
            'country' => 'US',
            'subdivision' => 'C-A',
        ], 'subdivision'];
        yield 'a tax number with other signs' => [[
            'country' => 'US',
            'taxNumber' => '12-345<b>',
        ], 'taxNumber'];
        yield 'a VAT number of another country' => [[
            'country' => 'NL',
            'taxNumber' => 'BE0123456749',
        ], 'taxNumber'];
        yield 'a chamber of commerce number with other signs' => [[
            'chamberOfCommerceNumber' => '4012<script>',
        ], 'chamberOfCommerceNumber'];
        yield 'an IBAN with a wrong check' => [[
            'iban' => 'NL00ABNA0417164300',
        ], 'iban'];
        yield 'an invoice address that is none' => [[
            'invoiceEmail' => 'boekhouding',
        ], 'invoiceEmail'];
        yield 'a payment term over a year' => [[
            'paymentTermDays' => 400,
        ], 'paymentTermDays'];
        yield 'a VAT answer that is no choice' => [[
            'taxStatus' => 'sometimes',
        ], 'taxStatus'];
        yield 'a threshold answer that is no choice' => [[
            'euThreshold' => 'maybe',
        ], 'euThreshold'];
        yield 'a VAT registration in a country without bundled rates' => [[
            'vatRegistrations' => ['US'],
        ], 'vatRegistrations'];
        yield 'a VAT registration in an EU country' => [[
            'vatRegistrations' => ['DE'],
        ], 'vatRegistrations'];
        yield 'VAT registrations that are no list' => [[
            'vatRegistrations' => 'GB',
        ], 'vatRegistrations'];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('refused')]
    public function testRefusesAndNamesTheSetting(array $data, string $property): void
    {
        try {
            new ShopSettingsDataMapper()->apply(new ShopSettings(), $data);
            self::fail('Expected the settings to be refused.');
        } catch (InvalidShopSettings $exception) {
            self::assertSame($property, $exception->property);
        }
    }
}
