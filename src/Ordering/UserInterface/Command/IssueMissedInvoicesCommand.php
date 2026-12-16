<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\UserInterface\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Yiggle\Hive\Ordering\Application\Invoice\MissedInvoices;

/**
 * Issues the invoices that paid orders missed now, after the cause is fixed or to see what is still missing.
 *
 * @internal
 */
#[AsCommand(name: 'yiggle:hive:invoices:issue-missed', description: 'Issue the invoices of paid orders that did not get one.')]
final class IssueMissedInvoicesCommand extends Command
{
    public function __construct(
        private readonly MissedInvoices $missedInvoices,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $issued = $this->missedInvoices->issue();
        $missed = $this->missedInvoices->count();
        if ($missed > 0) {
            $io->warning(\sprintf('%d invoice(s) issued, %d paid order(s) still without one. Fill in the business details in the shop settings; the log says why an order failed.', $issued, $missed));

            return Command::FAILURE;
        }

        $io->success(\sprintf('%d invoice(s) issued; every paid order that is owed an invoice has one.', $issued));

        return Command::SUCCESS;
    }
}
