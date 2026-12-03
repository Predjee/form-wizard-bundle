<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Discount;

/**
 * A payment restarted after the hold on its single-use code ran out, and another visitor holds or used the code since.
 *
 * @internal
 */
final class DiscountCodeTaken extends \RuntimeException
{
    public function __construct(string $code)
    {
        parent::__construct(\sprintf('Discount code "%s" is held or used by another submission.', $code));
    }
}
