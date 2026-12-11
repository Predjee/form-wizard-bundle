<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application\OrderSummary;

/**
 * One message in the order summary; `subject` names the item it is about, such as the sold-out product.
 *
 * @api
 * @experimental
 */
final readonly class OrderSummaryNotice
{
    public function __construct(
        public OrderSummaryNoticeKind $kind,
        public ?string $subject = null,
    ) {
    }
}
