<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Console;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\Hive\Submission\Application\Privacy\PersonalDataSectionInterface;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\Hive\Submission\Infrastructure\Doctrine\PersonalDataFinder;
use Yiggle\Hive\Submission\Infrastructure\Doctrine\SubmissionPurger;

/**
 * GDPR access and erasure requests: finds every submission, over all forms, that contains the given
 * e-mail address as an answer. Shows them, writes them as JSON, or deletes them including uploads; a submission
 * whose invoice the law requires to keep stays as a record without answers.
 *
 * @internal
 */
#[AsCommand(name: 'yiggle:hive:personal-data', description: 'Find, export or delete the submissions that contain an e-mail address.')]
final class PersonalDataCommand extends Command
{
    public function __construct(
        private readonly PersonalDataFinder $finder,
        private readonly SubmissionPurger $purger,
        private readonly EntityManagerInterface $em,
        /**
         * @var iterable<PersonalDataSectionInterface>
         */
        #[AutowireIterator(PersonalDataSectionInterface::TAG)]
        private readonly iterable $sections = [],
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'E-mail address of the person')
            ->addOption('export', null, InputOption::VALUE_REQUIRED, 'Write the submissions as JSON to this file')
            ->addOption('delete', null, InputOption::VALUE_NONE, 'Delete the submissions and their uploads');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = mb_strtolower(trim((string) $input->getArgument('email')));
        if (filter_var($email, \FILTER_VALIDATE_EMAIL) === false) {
            $io->error('Pass a valid e-mail address.');

            return Command::INVALID;
        }

        $found = $this->finder->withEmail($email);
        $sections = array_values([...$this->sections]);
        $this->show($io, $found, $sections);

        $export = $input->getOption('export');
        if (\is_string($export) && $export !== '' && ! $this->export($io, $found, $sections, $export)) {
            return Command::FAILURE;
        }
        if ($input->getOption('delete') === true && $found !== []) {
            $this->erase($io, $found);
        }

        return Command::SUCCESS;
    }

    /**
     * @param list<WizardSubmissionInterface> $found
     * @param list<PersonalDataSectionInterface> $sections
     */
    private function show(SymfonyStyle $io, array $found, array $sections): void
    {
        $io->table(
            ['Form', 'Submission', 'Date', 'Status', ...array_map(static fn (PersonalDataSectionInterface $section): string => $section->label(), $sections)],
            array_map(static fn (WizardSubmissionInterface $submission): array => [
                $submission->getForm()->getTitle(),
                $submission->getUuid(),
                $submission->getCreatedAt()->format('d-m-Y H:i'),
                $submission->getStatus()->value,
                ...array_map(static fn (PersonalDataSectionInterface $section): string => $section->summarize($submission), $sections),
            ], $found),
        );
    }

    /**
     * @param list<WizardSubmissionInterface> $found
     * @param list<PersonalDataSectionInterface> $sections
     */
    private function export(SymfonyStyle $io, array $found, array $sections, string $path): bool
    {
        $json = json_encode(array_map(static fn (WizardSubmissionInterface $submission): array => [
            'form' => $submission->getForm()->getTitle(),
            'submission' => $submission->getUuid(),
            'createdAt' => $submission->getCreatedAt()->format(\DATE_ATOM),
            'status' => $submission->getStatus()->value,
            ...array_combine(
                array_map(static fn (PersonalDataSectionInterface $section): string => $section->key(), $sections),
                array_map(static fn (PersonalDataSectionInterface $section): array => $section->export($submission), $sections),
            ),
            'total' => $submission->getTotalAmount(),
            'answers' => $submission->getData(),
        ], $found), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
        if (@file_put_contents($path, $json) === false) {
            $io->error(\sprintf('Could not write %s.', $path));

            return false;
        }
        $io->success(\sprintf('Wrote %d submission(s) to %s.', \count($found), $path));

        return true;
    }

    /**
     * @param non-empty-list<WizardSubmissionInterface> $found
     */
    private function erase(SymfonyStyle $io, array $found): void
    {
        if (! $io->confirm(\sprintf('Delete %d submission(s) and their uploads permanently?', \count($found)), false)) {
            return;
        }
        $deleted = 0;
        foreach ($found as $submission) {
            $deleted += $this->purger->erase($submission) ? 1 : 0;
        }
        $this->em->flush();
        $io->success(\sprintf('Deleted %d submission(s).', $deleted));
        if ($deleted < \count($found)) {
            $io->note(\sprintf('Kept %d submission(s) as a record without answers and uploads, as the law requires keeping their invoice.', \count($found) - $deleted));
        }
    }
}
