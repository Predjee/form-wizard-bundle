<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Refund;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\Refund;
use Yiggle\FormWizardBundle\Shared\Domain\Money\Money;

/**
 * What a refund of a selection sends back: the amount and the lines, worked out on the server.
 *
 * @phpstan-import-type RefundLine from Refund
 *
 * @internal
 */
final readonly class RefundPlan
{
    /**
     * @param list<RefundLine> $lines
     * @param bool             $completesOrder whether nothing of the order is left to refund afterwards
     */
    public function __construct(
        public Money $amount,
        public array $lines,
        public bool $completesOrder,
    ) {
    }
}
