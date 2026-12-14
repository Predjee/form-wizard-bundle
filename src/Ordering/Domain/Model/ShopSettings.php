<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\Hive\Ordering\Domain\Shop\ElectronicAddress;
use Yiggle\Hive\Ordering\Domain\Shop\Iban;
use Yiggle\Hive\Ordering\Domain\Shop\InvoiceNumberFormat;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Tax\Domain\Model\NonEuVatCountry;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;

/**
 * Who sells: business details, VAT status, who buys from where, and the invoice number format, one record per
 * installation.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_shop_settings')]
final class ShopSettings
{
    public const int ID = 1;

    public const string DEFAULT_COUNTRY = 'NL';

    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'integer')]
    private int $id = self::ID;

    #[ORM\Column(name: 'company_name', type: 'string', length: 120, nullable: true)]
    private ?string $companyName = null;

    #[ORM\Column(name: 'address', type: 'string', length: 160, nullable: true)]
    private ?string $address = null;

    #[ORM\Column(name: 'postal_code', type: 'string', length: 20, nullable: true)]
    private ?string $postalCode = null;

    #[ORM\Column(name: 'city', type: 'string', length: 80, nullable: true)]
    private ?string $city = null;

    #[ORM\Column(name: 'country', type: 'string', length: 2)]
    private string $country = self::DEFAULT_COUNTRY;

    #[ORM\Column(name: 'subdivision', type: 'string', length: 3, nullable: true)]
    private ?string $subdivision = null;

    #[ORM\Column(name: 'tax_number', type: 'string', length: 20, nullable: true)]
    private ?string $taxNumber = null;

    #[ORM\Column(name: 'chamber_of_commerce_number', type: 'string', length: 20, nullable: true)]
    private ?string $chamberOfCommerceNumber = null;

    #[ORM\Column(name: 'iban', type: 'string', length: 34, nullable: true)]
    private ?string $iban = null;

    #[ORM\Column(name: 'invoice_email', type: 'string', length: 180, nullable: true)]
    private ?string $invoiceEmail = null;

    #[ORM\Column(name: 'electronic_address', type: 'string', length: ElectronicAddress::MAX_LENGTH, nullable: true)]
    private ?string $electronicAddress = null;

    #[ORM\Column(name: 'payment_term_days', type: 'integer')]
    private int $paymentTermDays = 14;

    #[ORM\Column(name: 'charges_tax', type: 'boolean')]
    private bool $chargesTax = true;

    #[ORM\Column(name: 'check_vat_numbers', type: 'boolean', options: [
        'default' => false,
    ])]
    private bool $checkVatNumbers = false;

    #[ORM\Column(name: 'buyers', length: 30, enumType: Buyers::class, options: [
        'default' => 'consumers',
    ])]
    private Buyers $buyers = Buyers::Consumers;

    #[ORM\Column(name: 'sales_region', length: 20, enumType: SalesRegion::class, options: [
        'default' => 'home_country',
    ])]
    private SalesRegion $salesRegion = SalesRegion::HomeCountry;

    #[ORM\Column(name: 'above_eu_threshold', type: 'boolean', nullable: true)]
    private ?bool $aboveEuThreshold = null;

    /**
     * @var list<string>|null
     */
    #[ORM\Column(name: 'vat_registrations_outside_eu', type: 'json', nullable: true)]
    private ?array $vatRegistrationsOutsideEu = null;

    #[ORM\Column(name: 'invoice_prefix', type: 'string', length: 12)]
    private string $invoicePrefix = '';

    #[ORM\Column(name: 'invoice_number_with_year', type: 'boolean')]
    private bool $invoiceNumberWithYear = true;

    #[ORM\Column(name: 'invoice_number_digits', type: 'integer')]
    private int $invoiceNumberDigits = 5;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getCompanyName(): ?string
    {
        return $this->companyName;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function getPostalCode(): ?string
    {
        return $this->postalCode;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function changeAddress(?string $companyName, ?string $address, ?string $postalCode, ?string $city): void
    {
        $this->companyName = $companyName;
        $this->address = $address;
        $this->postalCode = $postalCode;
        $this->city = $city;
    }

    public function getCountry(): string
    {
        return $this->country;
    }

    /**
     * The country with, where its taxes differ per state or province, the ISO 3166-2 subdivision.
     */
    public function getJurisdiction(): TaxJurisdiction
    {
        return $this->subdivision === null
            ? TaxJurisdiction::country($this->country)
            : TaxJurisdiction::subdivision($this->country, $this->subdivision);
    }

    /**
     * Where the seller is established and their tax number change together: a number belongs to the state that issued
     * it. The caller checks the number's format for that state.
     */
    public function changeCountry(TaxJurisdiction $home, ?string $taxNumber): void
    {
        if ($home->locality !== null) {
            throw new \InvalidArgumentException('A seller is established in a country or one of its subdivisions.');
        }
        if ($taxNumber !== null && ($taxNumber === '' || \strlen($taxNumber) > 20)) {
            throw new \InvalidArgumentException('A tax number holds 1 to 20 characters.');
        }

        $this->country = $home->country;
        $this->subdivision = $home->subdivision;
        $this->taxNumber = $taxNumber;
    }

    public function getTaxNumber(): ?string
    {
        return $this->taxNumber;
    }

    public function getChamberOfCommerceNumber(): ?string
    {
        return $this->chamberOfCommerceNumber;
    }

    public function changeChamberOfCommerceNumber(?string $number): void
    {
        $this->chamberOfCommerceNumber = $number;
    }

    public function getIban(): ?Iban
    {
        return $this->iban === null ? null : Iban::tryFrom($this->iban);
    }

    public function changeIban(?Iban $iban): void
    {
        $this->iban = $iban?->value;
    }

    public function getInvoiceEmail(): ?string
    {
        return $this->invoiceEmail;
    }

    public function changeInvoiceEmail(?string $email): void
    {
        $this->invoiceEmail = $email;
    }

    /**
     * The Peppol address the seller gave; null when it is derived from the registration numbers.
     */
    public function getGivenElectronicAddress(): ?ElectronicAddress
    {
        return $this->electronicAddress === null ? null : ElectronicAddress::tryFrom($this->electronicAddress);
    }

    /**
     * Where the seller receives e-invoices: the address they gave, else the one their registration number implies.
     */
    public function getElectronicAddress(): ?ElectronicAddress
    {
        return $this->getGivenElectronicAddress()
            ?? ElectronicAddress::derivedFor($this->country, $this->chamberOfCommerceNumber, $this->chargesTax ? $this->taxNumber : null);
    }

    public function changeElectronicAddress(?ElectronicAddress $address): void
    {
        $this->electronicAddress = $address?->toString();
    }

    public function getPaymentTermDays(): int
    {
        return $this->paymentTermDays;
    }

    public function changePaymentTerm(int $days): void
    {
        if ($days < 0 || $days > 365) {
            throw new \InvalidArgumentException('A payment term is 0 to 365 days.');
        }

        $this->paymentTermDays = $days;
    }

    public function chargesTax(): bool
    {
        return $this->chargesTax;
    }

    public function changeTaxStatus(bool $chargesTax): void
    {
        $this->chargesTax = $chargesTax;
    }

    /**
     * Whether customers' VAT numbers are checked with VIES before they are reverse-charged.
     */
    public function checksVatNumbers(): bool
    {
        return $this->checkVatNumbers;
    }

    public function changeVatNumberCheck(bool $checkVatNumbers): void
    {
        $this->checkVatNumbers = $checkVatNumbers;
    }

    /**
     * Who buys, unless a form says otherwise.
     */
    public function getBuyers(): Buyers
    {
        return $this->buyers;
    }

    /**
     * Where the customers live, unless a form says otherwise.
     */
    public function getSalesRegion(): SalesRegion
    {
        return $this->salesRegion;
    }

    public function changeCustomers(Buyers $buyers, SalesRegion $salesRegion): void
    {
        $this->buyers = $buyers;
        $this->salesRegion = $salesRegion;
    }

    /**
     * The seller's answer to the EU threshold: above EUR 10,000 a year in goods sent and digital services
     * to consumers in other EU countries, or registered for OSS.
     */
    public function isAboveEuThreshold(): bool
    {
        return $this->aboveEuThreshold === true;
    }

    /**
     * Whether the administrator answered the threshold question; until then the shop counts as below it.
     */
    public function hasAnsweredEuThreshold(): bool
    {
        return $this->aboveEuThreshold !== null;
    }

    public function changeEuThreshold(bool $aboveEuThreshold): void
    {
        $this->aboveEuThreshold = $aboveEuThreshold;
    }

    /**
     * The countries outside the EU where the seller is registered for VAT and charges it to their consumers.
     *
     * @return list<string>
     */
    public function getVatRegistrationsOutsideEu(): array
    {
        return $this->vatRegistrationsOutsideEu ?? [];
    }

    /**
     * @param list<NonEuVatCountry> $countries
     */
    public function changeVatRegistrationsOutsideEu(array $countries): void
    {
        $codes = array_values(array_unique(array_map(static fn (NonEuVatCountry $country): string => $country->value, $countries)));
        sort($codes);

        $this->vatRegistrationsOutsideEu = $codes === [] ? null : $codes;
    }

    public function getInvoiceNumberFormat(): InvoiceNumberFormat
    {
        return new InvoiceNumberFormat($this->invoicePrefix, $this->invoiceNumberWithYear, $this->invoiceNumberDigits);
    }

    public function changeInvoiceNumberFormat(InvoiceNumberFormat $format): void
    {
        $this->invoicePrefix = $format->prefix;
        $this->invoiceNumberWithYear = $format->withYear;
        $this->invoiceNumberDigits = $format->digits;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function touch(\DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }

    /**
     * Every stored value by setting name, to compare before and after a change.
     *
     * @return array<string, string|int|bool|null>
     */
    public function values(): array
    {
        return [
            'companyName' => $this->companyName,
            'address' => $this->address,
            'postalCode' => $this->postalCode,
            'city' => $this->city,
            'country' => $this->country,
            'subdivision' => $this->subdivision,
            'taxNumber' => $this->taxNumber,
            'chamberOfCommerceNumber' => $this->chamberOfCommerceNumber,
            'iban' => $this->iban,
            'invoiceEmail' => $this->invoiceEmail,
            'electronicAddress' => $this->electronicAddress,
            'paymentTermDays' => $this->paymentTermDays,
            'chargesTax' => $this->chargesTax,
            'checkVatNumbers' => $this->checkVatNumbers,
            'buyers' => $this->buyers->value,
            'salesRegion' => $this->salesRegion->value,
            'aboveEuThreshold' => $this->aboveEuThreshold,
            'vatRegistrationsOutsideEu' => $this->vatRegistrationsOutsideEu === null ? null : implode(', ', $this->vatRegistrationsOutsideEu),
            'invoicePrefix' => $this->invoicePrefix,
            'invoiceNumberWithYear' => $this->invoiceNumberWithYear,
            'invoiceNumberDigits' => $this->invoiceNumberDigits,
        ];
    }
}
