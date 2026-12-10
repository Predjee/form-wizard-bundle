<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Yiggle\Hive\Form\Application\Validation\FormDefinitionValidator;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;

/**
 * @internal
 */
#[AsCommand(name: 'yiggle:hive:validate', description: 'Check all forms for empty steps, unlabelled fields, broken or contradicting rules, missing receivers and invalid prices.')]
final class ValidateFormsCommand extends Command
{
    public function __construct(
        private readonly FormRepositoryInterface $forms,
        private readonly FormDefinitionValidator $validator,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addOption('form', null, InputOption::VALUE_REQUIRED, 'Only check the form with this UUID.');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $uuid = $input->getOption('form');
        $forms = \is_string($uuid) ? array_filter([$this->forms->findWithStructure($uuid)]) : $this->forms->findAll();

        if ($forms === []) {
            $io->warning(\is_string($uuid) ? \sprintf('No form with UUID "%s".', $uuid) : 'There are no forms.');

            return \is_string($uuid) ? Command::FAILURE : Command::SUCCESS;
        }

        $invalid = 0;
        foreach ($forms as $form) {
            /** @var FormInterface $form */
            $problems = $this->validator->validate($form);
            if ($problems === []) {
                $io->writeln(\sprintf('<info>✔</info> %s <comment>(%s)</comment>', $form->getTitle(), $form->getUuid()));
                continue;
            }

            ++$invalid;
            $io->section(\sprintf('%s (%s)', $form->getTitle(), $form->getUuid()));
            $io->listing($problems);
        }

        if ($invalid > 0) {
            $io->error(\sprintf('%d of %d forms have problems.', $invalid, \count($forms)));

            return Command::FAILURE;
        }

        $io->success(\sprintf('All %d forms are valid.', \count($forms)));

        return Command::SUCCESS;
    }
}
