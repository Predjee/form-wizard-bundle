<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Ordering\Domain\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceTaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;

final class InvoiceTaxCategoryTest extends TestCase
{
    /**
     * @return iterable<string, array{TaxScheme, TaxCategory, int, ?SupplyKind, string, ?string}>
     */
    public static function decisions(): iterable
    {
        yield 'the seller\'s rate' => [TaxScheme::Origin, TaxCategory::Standard, 210000, SupplyKind::Admission, 'S', null];
        yield 'a reduced rate is standard-rated too' => [TaxScheme::Origin, TaxCategory::Reduced, 90000, SupplyKind::Admission, 'S', null];
        yield 'the customer\'s rate' => [TaxScheme::Destination, TaxCategory::Standard, 200000, SupplyKind::Digital, 'S', null];
        yield 'a zero rate' => [TaxScheme::Origin, TaxCategory::Zero, 0, SupplyKind::GoodsSent, 'Z', null];
        yield 'an exempt price or a seller without tax' => [TaxScheme::Exempt, TaxCategory::Exempt, 0, SupplyKind::Admission, 'E', null];
        yield 'a reverse-charged service' => [TaxScheme::ReverseCharge, TaxCategory::Standard, 0, SupplyKind::Service, 'AE', 'VATEX-EU-AE'];
        yield 'goods sent to a business in another EU country' => [TaxScheme::ReverseCharge, TaxCategory::Standard, 0, SupplyKind::GoodsSent, 'K', 'VATEX-EU-IC'];
        yield 'goods sent out of the EU' => [TaxScheme::ZeroRated, TaxCategory::Standard, 0, SupplyKind::GoodsSent, 'G', 'VATEX-EU-G'];
        yield 'a service to a business outside the EU' => [TaxScheme::ZeroRated, TaxCategory::Standard, 0, SupplyKind::Service, 'O', 'VATEX-EU-O'];
        yield 'a decision from before what was sold was known' => [TaxScheme::ZeroRated, TaxCategory::Standard, 0, null, 'O', 'VATEX-EU-O'];
    }

    #[DataProvider('decisions')]
    public function testATaxDecisionHasOneEInvoiceVatCategory(TaxScheme $scheme, TaxCategory $category, int $ratePpm, ?SupplyKind $supplyKind, string $code, ?string $reason): void
    {
        $tax = InvoiceTaxCategory::of(new TaxDecision($category, $ratePpm, TaxJurisdiction::country('NL'), $scheme, $supplyKind));

        self::assertSame($code, $tax->value);
        self::assertSame($reason, $tax->exemptionReasonCode());
    }
}
