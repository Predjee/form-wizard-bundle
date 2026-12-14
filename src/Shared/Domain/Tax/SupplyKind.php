<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Domain\Tax;

/**
 * What is sold, as EU VAT sees it: it decides whose VAT applies to a customer abroad.
 *
 * @api
 */
enum SupplyKind: string
{
    /**
     * The key of a price field's setting that holds what it sells; a price without one sells admission.
     */
    public const string CONFIG_KEY = 'supplyKind';

    /**
     * Admission to an event or activity on location: the VAT of where it takes place, never reverse charged.
     */
    case Admission = 'admission';

    /**
     * Any other service: the seller's VAT for consumers, reverse charged for businesses in another EU country.
     */
    case Service = 'service';

    /**
     * Goods sent to the customer: the customer's VAT above the EU threshold, else the seller's.
     */
    case GoodsSent = 'goods_sent';

    /**
     * Goods the customer collects: the seller's VAT.
     */
    case GoodsCollected = 'goods_collected';

    /**
     * Digital services: the customer's VAT above the EU threshold, else the seller's.
     */
    case Digital = 'digital';

    /**
     * Admission to an event or activity attended online, live-streamed: a consumer's own VAT from the first euro,
     * reverse charged for businesses in another EU country.
     */
    case VirtualEvent = 'virtual_event';

    /**
     * Reads a price field's supply kind setting.
     */
    public static function fromConfig(mixed $value): ?self
    {
        return \is_string($value) ? self::tryFrom($value) : null;
    }

    /**
     * What is sold where a consumer abroad pays their own country's VAT once the seller is above the EU threshold.
     *
     * @return list<self>
     */
    public static function followingTheThreshold(): array
    {
        return [self::GoodsSent, self::Digital];
    }

    /**
     * What is sold where a consumer outside the EU pays their own country's VAT once the seller is registered there.
     *
     * @return list<self>
     */
    public static function taxedWhereRegisteredOutsideEu(): array
    {
        return [self::Digital];
    }

    /**
     * Whether a business customer's VAT number can change the VAT: for admission and goods collected it never does.
     */
    public function dependsOnVatNumber(): bool
    {
        return ! \in_array($this, [self::Admission, self::GoodsCollected], true);
    }
}
