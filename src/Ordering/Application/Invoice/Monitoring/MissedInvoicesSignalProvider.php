<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Invoice\Monitoring;

use Yiggle\Hive\Ordering\Application\Invoice\MissedInvoices;
use Yiggle\Hive\Processing\Application\Monitoring\ProcessingHealth;
use Yiggle\Hive\Processing\Application\Monitoring\ProcessingSignalProviderInterface;
use Yiggle\Hive\Processing\Application\Monitoring\Signal;
use Yiggle\Hive\Processing\Application\Monitoring\SignalStatus;

/**
 * Warns about paid orders that are owed an invoice and have none, usually because a business detail is missing.
 *
 * @internal
 */
final readonly class MissedInvoicesSignalProvider implements ProcessingSignalProviderInterface
{
    public const string MISSED_INVOICES = 'missed_invoices';

    public function __construct(
        private MissedInvoices $missedInvoices,
    ) {
    }

    #[\Override]
    public function signals(\DateTimeImmutable $now): array
    {
        $missed = $this->missedInvoices->count();

        return [new Signal(self::MISSED_INVOICES, ProcessingHealth::countStatus($missed, SignalStatus::Warning), $missed)];
    }

    #[\Override]
    public function thresholds(): array
    {
        return [];
    }
}
