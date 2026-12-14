<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Invoice\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\Hive\Ordering\Application\Invoice\Message\IssueMissedInvoices;
use Yiggle\Hive\Ordering\Application\Invoice\MissedInvoices;

/**
 * @internal
 */
#[AsMessageHandler]
final readonly class IssueMissedInvoicesHandler
{
    public function __construct(
        private MissedInvoices $missedInvoices,
    ) {
    }

    public function __invoke(IssueMissedInvoices $message): void
    {
        $this->missedInvoices->issue();
    }
}
