<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Infrastructure\Compat;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Runs a command under its name from before the rename to Yiggle Hive (`FormWizardNames::OLD_COMMANDS`) until 2.0.
 * A hidden command instead of a Symfony alias, so `list` only shows the new names.
 *
 * @internal
 */
final class DeprecatedCommandName extends Command
{
    public function __construct(
        string $oldName,
        private readonly string $newName,
    ) {
        parent::__construct($oldName);
        $this->setHidden();
    }

    #[\Override]
    public function run(InputInterface $input, OutputInterface $output): int
    {
        trigger_deprecation('yiggle/hive-bundle', '0.6', 'The "%s" command is deprecated, use "%s" instead; it will be removed in 2.0.', $this->getName(), $this->newName);

        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $errorOutput->writeln(\sprintf('<comment>"%s" is deprecated and stops working in 2.0; use "%s".</comment>', $this->getName(), $this->newName));

        $application = $this->getApplication() ?? throw new \LogicException(\sprintf('The "%s" command needs an application to run "%s".', $this->getName(), $this->newName));

        // The new command binds the input to its own definition, so options and arguments pass through unchanged.
        return $application->find($this->newName)->run($input, $output);
    }
}
