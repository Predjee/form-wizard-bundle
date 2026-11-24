<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Upload\UserInterface\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Yiggle\FormWizardBundle\Upload\Application\Storage\WizardFileStorageInterface;

/**
 * @internal
 */
#[AsCommand(name: 'yiggle:form-wizard:purge-uploads', description: 'Delete uploads of forms that were never finished.')]
final class PurgeUploadsCommand extends Command
{
    public function __construct(
        private readonly WizardFileStorageInterface $storage,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addOption('older-than', null, InputOption::VALUE_REQUIRED, 'Age in hours of the temporary uploads to delete', '24');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $hours = max(1, (int) $input->getOption('older-than'));
        $deleted = $this->storage->purgeTemporary(new \DateTimeImmutable(sprintf('-%d hours', $hours)));
        $output->writeln(sprintf('Deleted %d unfinished upload(s) older than %d hours.', $deleted, $hours));

        return Command::SUCCESS;
    }
}
