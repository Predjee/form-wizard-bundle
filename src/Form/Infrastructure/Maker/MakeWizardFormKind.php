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
final class MakeWizardFormKind extends AbstractMaker
{
    #[\Override]
    public static function getCommandName(): string
    {
        return 'make:wizard-form-kind';
    }

    public static function getCommandDescription(): string
    {
        return 'Create a form wizard form kind skeleton.';
    }

    #[\Override]
    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command->addArgument('name', InputArgument::OPTIONAL, 'Name of the form kind (e.g. <fg=yellow>Checkout</>)');
    }

    #[\Override]
    public function configureDependencies(DependencyBuilder $dependencies): void
    {
    }

    #[\Override]
    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        $kind = $generator->createClassNameDetails((string) $input->getArgument('name'), 'FormWizard\\Kind\\', 'FormKind');
        $key = Str::asSnakeCase(Str::removeSuffix($kind->getShortName(), 'FormKind'));

        $generator->generateClass($kind->getFullName(), __DIR__ . '/../../../../config/skeleton/FormKind.tpl.php', [
            'key' => $key,
        ]);
        $generator->writeChanges();

        $this->writeSuccessMessage($io);
        $io->text([
            'Next: add the label translations (domain <info>admin</info>), choose the field types and the required steps.',
            'Run the bundle\'s migrations once if you have not: forms keep their kind in <info>fw_forms.kind</info>.',
        ]);
    }
}
