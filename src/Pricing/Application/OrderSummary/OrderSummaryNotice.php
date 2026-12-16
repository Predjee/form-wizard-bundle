<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application\OrderSummary;

/**
 * @api
 */
final readonly class OrderSummaryNotice
{
    public function __construct(
        public OrderSummaryNoticeKind $kind,
        public ?string $subject = null,
    ) {
    }
}
