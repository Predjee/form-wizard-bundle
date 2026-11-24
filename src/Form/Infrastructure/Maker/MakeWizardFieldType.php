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
final class MakeWizardFieldType extends AbstractMaker
{
    private const string SKELETON = __DIR__ . '/../../../config/skeleton/';

    #[\Override]
    public static function getCommandName(): string
    {
        return 'make:wizard-field-type';
    }

    public static function getCommandDescription(): string
    {
        return 'Create a form wizard field type: handler, admin translations and a test.';
    }

    #[\Override]
    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command->addArgument('name', InputArgument::OPTIONAL, 'Name of the field type (e.g. <fg=yellow>Rating</>)');
    }

    #[\Override]
    public function configureDependencies(DependencyBuilder $dependencies): void
    {
    }

    #[\Override]
    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        $name = (string) $input->getArgument('name');
        $handler = $generator->createClassNameDetails($name, 'FormWizard\\FieldType\\', 'FieldTypeHandler');
        $key = Str::asSnakeCase(Str::removeSuffix($handler->getShortName(), 'FieldTypeHandler'));
        $label = ucfirst(str_replace('_', ' ', $key));

        $generator->generateClass($handler->getFullName(), self::SKELETON . 'FieldTypeHandler.tpl.php', [
            'key' => $key,
        ]);

        $test = $generator->createClassNameDetails($handler->getShortName() . 'Test', 'Tests\\FormWizard\\FieldType\\');
        $generator->generateFile(
            'tests/FormWizard/FieldType/' . $test->getShortName() . '.php',
            self::SKELETON . 'FieldTypeHandlerTest.tpl.php',
            [
                'namespace' => Str::getNamespace($test->getFullName()),
                'class_name' => $test->getShortName(),
                'handler_class' => $handler->getFullName(),
                'handler_short' => $handler->getShortName(),
                'key' => $key,
            ],
        );

        $snippets = [];
        foreach ([
            'en' => $label,
            'nl' => $label,
        ] as $locale => $title) {
            $snippet = \sprintf("yiggle_form_wizard:\n  admin:\n    field:\n      type:\n        %s: \"%s\"\n", $key, $title);
            $path = \sprintf('translations/admin.%s.yaml', $locale);
            if (is_file($generator->getRootDirectory() . '/' . $path)) {
                $snippets[$path] = $snippet;
            } else {
                $generator->dumpFile($path, $snippet);
            }
        }

        $generator->writeChanges();
        $this->writeSuccessMessage($io);

        foreach ($snippets as $path => $snippet) {
            $io->text(\sprintf('Add the field type label to <info>%s</info>:', $path));
            $io->writeln($snippet);
        }
        $io->text([
            'Next: build the Symfony form options in <info>buildSymfonyOptions()</info> and the admin settings in <info>getSuluProperties()</info>.',
            'Rebuild nothing: the admin picks up the new type from its metadata.',
        ]);
    }
}
