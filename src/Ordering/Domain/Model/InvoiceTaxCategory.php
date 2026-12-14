<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;

/**
 * The VAT category code an e-invoice gives a line (EN 16931 BT-151, UNCL 5305), with the exemption reason code
 * (BT-121, VATEX) every category without VAT needs.
 *
 * @internal
 */
enum InvoiceTaxCategory: string
{
    case Standard = 'S';
    case Zero = 'Z';
    case Exempt = 'E';
    case ReverseCharge = 'AE';
    case IntraCommunitySupply = 'K';
    case Export = 'G';
    case OutsideScope = 'O';

    public static function of(TaxDecision $tax): self
    {
        return match ($tax->scheme) {
            TaxScheme::Origin, TaxScheme::Destination => $tax->ratePpm > 0 ? self::Standard : self::Zero,
            TaxScheme::Exempt => self::Exempt,
            TaxScheme::ReverseCharge => $tax->supplyKind === SupplyKind::GoodsSent ? self::IntraCommunitySupply : self::ReverseCharge,
            // A zero-rated service or digital supply leaves the EU: its place of supply lies outside EU VAT.
            TaxScheme::ZeroRated => $tax->supplyKind === SupplyKind::GoodsSent ? self::Export : self::OutsideScope,
        };
    }

    /**
     * Null where no code applies, and for an exemption, whose article the bundle does not know.
     */
    public function exemptionReasonCode(): ?string
    {
        return match ($this) {
            self::ReverseCharge => 'VATEX-EU-AE',
            self::IntraCommunitySupply => 'VATEX-EU-IC',
            self::Export => 'VATEX-EU-G',
            self::OutsideScope => 'VATEX-EU-O',
            self::Standard, self::Zero, self::Exempt => null,
        };
    }
}
