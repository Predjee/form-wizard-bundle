<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\Shop;

use Symfony\Component\Intl\Countries;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;
use Yiggle\Hive\Ordering\Domain\Shop\ElectronicAddress;
use Yiggle\Hive\Ordering\Domain\Shop\Iban;
use Yiggle\Hive\Ordering\Domain\Shop\InvoiceNumberFormat;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Tax\Domain\Model\NonEuVatCountry;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;
use Yiggle\Hive\Tax\Domain\Model\VatNumber;

/**
 * Turns the admin payload into shop settings and back. Every value is checked here, whatever the admin form allowed;
 * a missing key keeps the stored value.
 *
 * @internal
 */
final readonly class ShopSettingsDataMapper
{
    public const string TAX_CHARGED = 'charged';

    public const string TAX_NOT_CHARGED = 'not_charged';

    public const string ABOVE_THRESHOLD = 'above';

    public const string BELOW_THRESHOLD = 'below';

    /**
     * Read-only payload key: a form has its own customers abroad, so the cross-border questions matter even while the
     * shop sells at home.
     */
    public const string FORMS_SELL_ABROAD = 'formsSellAbroad';

    /**
     * Read-only payload key: a form has its own business buyers, so VAT numbers can be checked even while the shop
     * sells to consumers only.
     */
    public const string FORMS_SELL_TO_BUSINESSES = 'formsSellToBusinesses';

    /**
     * Read-only payload key: the seller countries whose tax regime asks for the state or province.
     */
    public const string REGION_COUNTRIES = 'regionCountries';

    private const string ERROR = 'yiggle_hive.commerce.shop_settings.errors.';

    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidShopSettings
     */
    public function apply(ShopSettings $settings, array $data): void
    {
        self::applyBusiness($settings, $data);
        self::applyInvoicing($settings, $data);
        self::applyVat($settings, $data);
        self::applyCustomers($settings, $data);
        $settings->changeInvoiceNumberFormat(self::invoiceNumberFormat($settings->getInvoiceNumberFormat(), $data));
    }

    /**
     * @return array<string, mixed>
     */
    public function read(ShopSettings $settings): array
    {
        $format = $settings->getInvoiceNumberFormat();

        return [
            'companyName' => $settings->getCompanyName(),
            'address' => $settings->getAddress(),
            'postalCode' => $settings->getPostalCode(),
            'city' => $settings->getCity(),
            'country' => $settings->getCountry(),
            'subdivision' => $settings->getJurisdiction()->subdivision,
            'taxNumber' => $settings->getTaxNumber(),
            'chamberOfCommerceNumber' => $settings->getChamberOfCommerceNumber(),
            'iban' => $settings->getIban()?->formatted(),
            'invoiceEmail' => $settings->getInvoiceEmail(),
            'electronicAddress' => $settings->getGivenElectronicAddress()?->toString(),
            'paymentTermDays' => $settings->getPaymentTermDays(),
            'taxStatus' => $settings->chargesTax() ? self::TAX_CHARGED : self::TAX_NOT_CHARGED,
            'checkVatNumbers' => $settings->checksVatNumbers(),
            'buyers' => $settings->getBuyers()->value,
            'salesRegion' => $settings->getSalesRegion()->value,
            'euThreshold' => match (true) {
                ! $settings->hasAnsweredEuThreshold() => null,
                $settings->isAboveEuThreshold() => self::ABOVE_THRESHOLD,
                default => self::BELOW_THRESHOLD,
            },
            'vatRegistrations' => $settings->getVatRegistrationsOutsideEu(),
            'invoicePrefix' => $format->prefix,
            'invoiceNumberWithYear' => $format->withYear,
            'invoiceNumberDigits' => $format->digits,
        ];
    }

    /**
     * Who sells: address, country and subdivision with tax number, chamber of commerce number and IBAN.
     *
     * @param array<string, mixed> $data
     */
    private static function applyBusiness(ShopSettings $settings, array $data): void
    {
        $settings->changeAddress(
            self::textOr($data, 'companyName', 120, $settings->getCompanyName()),
            self::textOr($data, 'address', 160, $settings->getAddress()),
            self::textOr($data, 'postalCode', 20, $settings->getPostalCode()),
            self::textOr($data, 'city', 80, $settings->getCity()),
        );

        $settings->changeCountry($home = self::home($settings, $data), self::taxNumber($settings, $data, $home->country));

        if (\array_key_exists('chamberOfCommerceNumber', $data)) {
            $number = self::text($data, 'chamberOfCommerceNumber', 20);
            if ($number !== null && preg_match('/^[A-Za-z0-9 .\/-]+$/', $number) !== 1) {
                throw InvalidShopSettings::for('chamberOfCommerceNumber', self::ERROR . 'chamber_of_commerce_number');
            }
            $settings->changeChamberOfCommerceNumber($number);
        }

        if (\array_key_exists('iban', $data)) {
            $iban = self::text($data, 'iban', 42);
            $validIban = $iban === null ? null : Iban::tryFrom($iban);
            if ($iban !== null && $validIban === null) {
                throw InvalidShopSettings::for('iban', self::ERROR . 'iban');
            }
            $settings->changeIban($validIban);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function home(ShopSettings $settings, array $data): TaxJurisdiction
    {
        $country = \array_key_exists('country', $data) ? self::string($data, 'country') : $settings->getCountry();
        if (preg_match('/^[A-Z]{2}$/D', $country) !== 1 || ! Countries::exists($country)) {
            throw InvalidShopSettings::for('country', self::ERROR . 'country');
        }
        $subdivision = \array_key_exists('subdivision', $data)
            ? self::text($data, 'subdivision', 3)
            : $settings->getJurisdiction()->subdivision;
        if ($subdivision === null) {
            return TaxJurisdiction::country($country);
        }

        try {
            return TaxJurisdiction::subdivision($country, strtoupper($subdivision));
        } catch (\InvalidArgumentException) {
            throw InvalidShopSettings::for('subdivision', self::ERROR . 'subdivision');
        }
    }

    /**
     * An EU VAT number in the format of the state that issued it; elsewhere any number as the tax office writes it.
     *
     * @param array<string, mixed> $data
     */
    private static function taxNumber(ShopSettings $settings, array $data, string $country): ?string
    {
        $number = \array_key_exists('taxNumber', $data) ? self::text($data, 'taxNumber', 20) : $settings->getTaxNumber();
        if ($number === null) {
            return null;
        }
        if (\in_array($country, VatNumber::countries(), true)) {
            return (VatNumber::tryFrom($number, $country) ?? throw InvalidShopSettings::for('taxNumber', self::ERROR . 'vat_number'))->value;
        }
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9 .\/-]*$/D', $number) !== 1) {
            throw InvalidShopSettings::for('taxNumber', self::ERROR . 'tax_number');
        }

        return $number;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function applyVat(ShopSettings $settings, array $data): void
    {
        if (\array_key_exists('taxStatus', $data)) {
            $settings->changeTaxStatus(match ($data['taxStatus']) {
                self::TAX_CHARGED => true,
                self::TAX_NOT_CHARGED => false,
                default => throw InvalidShopSettings::for('taxStatus', self::ERROR . 'tax_status'),
            });
        }

        if (\array_key_exists('checkVatNumbers', $data)) {
            $settings->changeVatNumberCheck($data['checkVatNumbers'] === true);
        }

        // No answer keeps it unanswered; the shop settings only ask it while the shop or a form sells abroad.
        if (($data['euThreshold'] ?? null) !== null) {
            $settings->changeEuThreshold(match ($data['euThreshold']) {
                self::ABOVE_THRESHOLD => true,
                self::BELOW_THRESHOLD => false,
                default => throw InvalidShopSettings::for('euThreshold', self::ERROR . 'eu_threshold'),
            });
        }

        if (\array_key_exists('vatRegistrations', $data)) {
            $settings->changeVatRegistrationsOutsideEu(self::vatRegistrations($data['vatRegistrations']));
        }
    }

    /**
     * Who buys and where; a missing answer keeps what is stored.
     *
     * @param array<string, mixed> $data
     */
    private static function applyCustomers(ShopSettings $settings, array $data): void
    {
        $buyers = \array_key_exists('buyers', $data)
            ? (\is_string($data['buyers']) ? Buyers::tryFrom($data['buyers']) : null) ?? throw InvalidShopSettings::for('buyers', self::ERROR . 'buyers')
            : $settings->getBuyers();
        $region = \array_key_exists('salesRegion', $data)
            ? (\is_string($data['salesRegion']) ? SalesRegion::tryFrom($data['salesRegion']) : null) ?? throw InvalidShopSettings::for('salesRegion', self::ERROR . 'sales_region')
            : $settings->getSalesRegion();
        $settings->changeCustomers($buyers, $region);
    }

    /**
     * @return list<NonEuVatCountry>
     */
    private static function vatRegistrations(mixed $value): array
    {
        if ($value === null) {
            return [];
        }
        if (! \is_array($value) || ! array_is_list($value)) {
            throw InvalidShopSettings::for('vatRegistrations', self::ERROR . 'vat_registrations');
        }

        return array_map(static fn (mixed $code): NonEuVatCountry => (\is_string($code) ? NonEuVatCountry::tryFrom($code) : null)
            ?? throw InvalidShopSettings::for('vatRegistrations', self::ERROR . 'vat_registrations'), $value);
    }

    /**
     * Where invoices go, where e-invoices are received and when they are due.
     *
     * @param array<string, mixed> $data
     */
    private static function applyInvoicing(ShopSettings $settings, array $data): void
    {
        if (\array_key_exists('invoiceEmail', $data)) {
            $email = self::text($data, 'invoiceEmail', 180);
            if ($email !== null && filter_var($email, \FILTER_VALIDATE_EMAIL) === false) {
                throw InvalidShopSettings::for('invoiceEmail', self::ERROR . 'invoice_email');
            }
            $settings->changeInvoiceEmail($email);
        }

        if (\array_key_exists('electronicAddress', $data)) {
            $given = self::text($data, 'electronicAddress', ElectronicAddress::MAX_LENGTH * 2);
            $address = $given === null ? null : ElectronicAddress::tryFrom($given);
            if ($given !== null && $address === null) {
                throw InvalidShopSettings::for('electronicAddress', self::ERROR . 'electronic_address');
            }
            $settings->changeElectronicAddress($address);
        }

        if (\array_key_exists('paymentTermDays', $data)) {
            $days = self::integer($data, 'paymentTermDays');
            if ($days === null || $days < 0 || $days > 365) {
                throw InvalidShopSettings::for('paymentTermDays', self::ERROR . 'payment_term');
            }
            $settings->changePaymentTerm($days);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function invoiceNumberFormat(InvoiceNumberFormat $current, array $data): InvoiceNumberFormat
    {
        $prefix = \array_key_exists('invoicePrefix', $data) ? (self::text($data, 'invoicePrefix', InvoiceNumberFormat::MAX_PREFIX_LENGTH) ?? '') : $current->prefix;
        $withYear = \array_key_exists('invoiceNumberWithYear', $data) ? $data['invoiceNumberWithYear'] === true : $current->withYear;
        $digits = \array_key_exists('invoiceNumberDigits', $data) ? self::integer($data, 'invoiceNumberDigits') : $current->digits;
        if ($digits === null || $digits < InvoiceNumberFormat::MIN_DIGITS || $digits > InvoiceNumberFormat::MAX_DIGITS) {
            throw InvalidShopSettings::for('invoiceNumberDigits', self::ERROR . 'invoice_number_digits');
        }

        try {
            return new InvoiceNumberFormat($prefix, $withYear, $digits);
        } catch (\InvalidArgumentException) {
            throw InvalidShopSettings::for('invoicePrefix', self::ERROR . 'invoice_prefix');
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function textOr(array $data, string $property, int $limit, ?string $stored): ?string
    {
        return \array_key_exists($property, $data) ? self::text($data, $property, $limit) : $stored;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function text(array $data, string $property, int $limit): ?string
    {
        $value = $data[$property] ?? null;
        if ($value === null) {
            return null;
        }
        if (! \is_string($value) || preg_match('/[\x00-\x1F\x7F]/', $value) === 1 || mb_strlen(trim($value)) > $limit) {
            throw InvalidShopSettings::for($property, self::ERROR . 'text');
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function string(array $data, string $property): string
    {
        $value = $data[$property] ?? null;

        return \is_string($value) ? $value : '';
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function integer(array $data, string $property): ?int
    {
        $value = $data[$property] ?? null;
        if (\is_int($value)) {
            return $value;
        }

        return \is_string($value) && preg_match('/^\d{1,4}$/', $value) === 1 ? (int) $value : null;
    }
}
