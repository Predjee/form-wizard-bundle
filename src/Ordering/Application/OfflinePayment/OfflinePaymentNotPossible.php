<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\OfflinePayment;

/**
 * A payment received by hand that the bundle refuses to record or take back. The reason is a translation key under
 * `yiggle_hive.commerce.offline_payment.errors` in the `admin` domain.
 *
 * @internal
 */
final class OfflinePaymentNotPossible extends \DomainException
{
    public const string NOT_OFFLINE = 'not_offline';

    public const string NOT_OPEN = 'not_open';

    public const string WRONG_DAY = 'wrong_day';

    public const string INVOICED = 'invoiced';

    private function __construct(
        public readonly string $reason,
    ) {
        parent::__construct('yiggle_hive.commerce.offline_payment.errors.' . $reason);
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
