<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\UserInterface\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Yiggle\Hive\Commerce\Application\Tax\Official\ShopTaxRateFindings;
use Yiggle\Hive\Commerce\Application\Tax\Official\TaxRateCheck;

/**
 * Runs the check of the official VAT rates now, for a cron job without the scheduler or to see its result.
 *
 * @internal
 */
#[AsCommand(name: 'yiggle:hive:tax-rates:check', description: 'Compare the VAT rates with the official rates of the European Commission.')]
final class CheckOfficialTaxRatesCommand extends Command
{
    public function __construct(
        private readonly TaxRateCheck $check,
        private readonly ShopTaxRateFindings $findings,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $count = $this->check->run();
        if ($count === null) {
            $io->error('The official rates could not be read. Nothing changed; see the log for the reason.');

            return Command::FAILURE;
        }

        $open = \count($this->findings->open());
        $io->success(\sprintf('Checked. %d difference(s) in the EU, %d for this shop; the shop settings show them.', $count, $open));

        return Command::SUCCESS;
    }
}
