<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Maker;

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
final class MakeWizardOrderLineSource extends AbstractMaker
{
    #[\Override]
    public static function getCommandName(): string
    {
        return 'make:wizard-order-line-source';
    }

    public static function getCommandDescription(): string
    {
        return 'Create a form wizard order line source skeleton.';
    }

    #[\Override]
    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command
            ->addArgument('name', InputArgument::OPTIONAL, 'Name of the order line source (e.g. <fg=yellow>Cart</>)')
            ->addArgument('kind', InputArgument::OPTIONAL, 'Key of the form kind whose orders get the lines (e.g. <fg=yellow>checkout</>)');
    }

    #[\Override]
    public function configureDependencies(DependencyBuilder $dependencies): void
    {
    }

    #[\Override]
    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        $source = $generator->createClassNameDetails((string) $input->getArgument('name'), 'FormWizard\\OrderLineSource\\', 'OrderLineSource');
        $key = Str::asSnakeCase(Str::removeSuffix($source->getShortName(), 'OrderLineSource'));

        $generator->generateClass($source->getFullName(), __DIR__ . '/../../../../config/skeleton/OrderLineSource.tpl.php', [
            'key' => $key,
            'kind' => (string) $input->getArgument('kind'),
        ]);
        $generator->writeChanges();

        $this->writeSuccessMessage($io);
        $io->text([
            'Next: return the lines of your cart for the form.',
            'Orders of forms of that kind get the lines; the bundle prices and checks them.',
        ]);
    }
}
