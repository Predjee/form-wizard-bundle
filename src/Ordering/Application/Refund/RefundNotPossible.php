<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Refund;

/**
 * A refund the bundle refuses or the provider could not make. The reason is a translation key under
 * `yiggle_hive.commerce.refund.errors` in the `admin` domain.
 *
 * @internal
 */
final class RefundNotPossible extends \DomainException
{
    public const string NOT_PAID = 'not_paid';

    public const string NOTHING_SELECTED = 'nothing_selected';

    public const string UNKNOWN_LINE = 'unknown_line';

    public const string MORE_THAN_LEFT = 'more_than_left';

    public const string PROVIDER_CANNOT_REFUND = 'provider_cannot_refund';

    public const string PROVIDER_FAILED = 'provider_failed';

    public const string NOT_EXTRA = 'not_extra';

    private function __construct(
        public readonly string $reason,
        ?\Throwable $previous = null,
    ) {
        parent::__construct('yiggle_hive.commerce.refund.errors.' . $reason, 0, $previous);
    }

    public static function because(string $reason, ?\Throwable $previous = null): self
    {
        return new self($reason, $previous);
    }
}
