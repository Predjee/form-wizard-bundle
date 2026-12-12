<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Confirmation;

/**
 * @internal
 */
enum ConfirmationResult: string
{
    case SentAll = 'sent_all';
    case SentToCustomer = 'sent_to_customer';
    case NoCustomerAddress = 'no_customer_address';
    case NotFinished = 'not_finished';

    public function isSent(): bool
    {
        return $this === self::SentAll || $this === self::SentToCustomer;
    }
}
