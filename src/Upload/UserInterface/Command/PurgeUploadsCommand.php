<?php

declare(strict_types=1);

namespace Yiggle\Hive\Upload\UserInterface\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Yiggle\Hive\Upload\Application\Message\PurgeUnfinishedUploads;
use Yiggle\Hive\Upload\Application\Storage\FileStorageInterface;

/**
 * @internal
 */
#[AsCommand(name: 'yiggle:hive:purge-uploads', description: 'Delete uploads of forms that were never finished.')]
final class PurgeUploadsCommand extends Command
{
    public function __construct(
        private readonly FileStorageInterface $storage,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addOption('older-than', null, InputOption::VALUE_REQUIRED, 'Age in hours of the temporary uploads to delete', (string) PurgeUnfinishedUploads::MAX_AGE_HOURS);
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
