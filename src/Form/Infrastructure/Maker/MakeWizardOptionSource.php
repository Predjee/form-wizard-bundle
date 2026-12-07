<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Maker;

use Symfony\Bundle\MakerBundle\ConsoleStyle;
use Symfony\Bundle\MakerBundle\DependencyBuilder;
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Bundle\MakerBundle\InputConfiguration;
use Symfony\Bundle\MakerBundle\Maker\AbstractMaker;
use Symfony\Bundle\MakerBundle\Str;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;

/**
 * @internal Registered only when symfony/maker-bundle is installed.
 */
final class MakeWizardOptionSource extends AbstractMaker
{
    #[\Override]
    public static function getCommandName(): string
    {
        return 'make:wizard-option-source';
    }

    public static function getCommandDescription(): string
    {
        return 'Create a form wizard option source skeleton.';
    }

    #[\Override]
    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command->addArgument('name', InputArgument::OPTIONAL, 'Name of the option source (e.g. <fg=yellow>Workshops</>)');
    }

    #[\Override]
    public function configureDependencies(DependencyBuilder $dependencies): void
    {
    }

    #[\Override]
    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        $source = $generator->createClassNameDetails((string) $input->getArgument('name'), 'FormWizard\\OptionSource\\', 'OptionSource');
        $key = Str::asSnakeCase(Str::removeSuffix($source->getShortName(), 'OptionSource'));

        $generator->generateClass($source->getFullName(), __DIR__ . '/../../../../config/skeleton/OptionSource.tpl.php', [
            'key' => $key,
        ]);
        $generator->writeChanges();

        $this->writeSuccessMessage($io);
        $io->text([
            'Next: add the label translation (domain <info>admin</info>) and return your options.',
            'Editors pick the source under <info>Options from</info> in a choice-with-price field.',
        ]);
    }
}
