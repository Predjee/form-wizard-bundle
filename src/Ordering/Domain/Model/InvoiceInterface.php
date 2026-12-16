<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

/**
 * An invoice or credit note as hosts read it. Its changes are the bundle's own; only the
 * bundle implements this interface, so a minor release may add methods.
 *
 * A line's tax and a breakdown row carry the EN 16931 VAT category `code` (UNCL 5305) and the VATEX
 * `exemptionReason`, and a line its `unitCode` (UN/ECE Recommendation 20). The customer carries the billing `name`,
 * `street`, `postalCode`, `city` and business `reference` the form asked, and `countryCode`, also for a customer in the
 * seller's own country, where `country` stays null. The seller carries its Peppol `electronicAddress` (`scheme:id`)
 * where known. Invoices issued before 0.7 lack these keys.
 *
 * @phpstan-type Seller array{
 *     companyName: ?string,
 *     address: ?string,
 *     postalCode: ?string,
 *     city: ?string,
 *     country: string,
 *     taxNumber: ?string,
 *     chamberOfCommerceNumber: ?string,
 *     iban: ?string,
 *     email: ?string,
 *     chargesTax: bool,
 *     electronicAddress?: ?string,
 * }
 * @phpstan-type Customer array{
 *     country: ?string,
 *     business: bool,
 *     companyName: ?string,
 *     taxId: ?string,
 *     name?: ?string,
 *     street?: ?string,
 *     postalCode?: ?string,
 *     city?: ?string,
 *     countryCode?: string,
 *     reference?: ?string,
 * }
 * @phpstan-type Tax array{
 *     category: string,
 *     ratePpm: int,
 *     jurisdiction: string,
 *     scheme: string,
 *     supplyKind?: string|null,
 *     name: string,
 *     code?: string,
 *     exemptionReason?: string|null,
 * }
 * @phpstan-type Line array{
 *     kind: string,
 *     label: string,
 *     quantity: int,
 *     unitPriceMinor: int,
 *     unitPriceIncludesTax: bool,
 *     netMinor: int,
 *     taxMinor: int,
 *     grossMinor: int,
 *     unitCode?: string,
 *     tax: ?Tax,
 * }
 * @phpstan-type TaxRow array{
 *     ratePpm: int,
 *     scheme: string,
 *     jurisdiction: string,
 *     name: string,
 *     code?: string|null,
 *     exemptionReason?: string|null,
 *     netMinor: int,
 *     taxMinor: int,
 *     grossMinor: int,
 * }
 *
 * @api
 * @use-only
 */
interface InvoiceInterface
{
    public function getId(): string;

    public function getType(): InvoiceType;

    public function getNumber(): string;

    /**
     * Null once the order (with its submission) is deleted; the invoice itself stays.
     */
    public function getOrder(): ?OrderInterface;

    public function getIssueKey(): string;

    public function getIssuedAt(): \DateTimeImmutable;

    public function getCurrency(): string;

    public function getNetMinor(): int;

    public function getTaxMinor(): int;

    public function getTotalMinor(): int;

    /**
     * @return Seller
     */
    public function getSeller(): array;

    /**
     * @return Customer
     */
    public function getCustomer(): array;

    /**
     * @return list<Line>
     */
    public function getLines(): array;

    /**
     * VAT per rate, scheme and country, summed from the lines.
     *
     * @return list<TaxRow>
     */
    public function getTaxBreakdown(): array;

    /**
     * Whether the invoice must say that the customer accounts for the VAT.
     */
    public function isReverseCharged(): bool;

    public function getCreditedInvoiceNumber(): ?string;
}
