<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\OrderSummary;

/**
 * One message in the order summary; `subject` names the item it is about, such as the sold-out product.
 *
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
