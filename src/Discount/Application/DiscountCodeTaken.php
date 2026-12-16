<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Application;

/**
 * A restarted payment whose hold ran out, while another visitor held or used the code since.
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
