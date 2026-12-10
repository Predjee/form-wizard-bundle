<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Yaml\Yaml;
use Yiggle\Hive\Form\Application\Debug\DebugSectionInterface;
use Yiggle\Hive\Form\Application\Pricing\NullPriceCalculator;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\FieldType\PrefillableFieldTypeInterface;

/**
 * @internal
 */
#[AsCommand(name: 'debug:hive', description: 'Show the registered field types, module sections (such as payment providers) and the current configuration.')]
final class DebugHiveCommand extends Command
{
    /**
     * @param array<string, mixed> $config
     * @param iterable<DebugSectionInterface> $sections
     */
    public function __construct(
        private readonly FieldTypeRegistryInterface $fieldTypes,
        #[Autowire(param: 'yiggle_hive.config')]
        private readonly array $config,
        #[AutowireIterator(DebugSectionInterface::TAG)]
        private readonly iterable $sections = [],
        private readonly PriceCalculatorInterface $prices = new NullPriceCalculator(),
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $yes = static fn (bool $value): string => $value ? 'yes' : '';

        $io->section('Field types');
        $rows = [];
        foreach ($this->fieldTypes->all() as $key => $handler) {
            $rows[] = [
                $key,
                $handler::class,
                $yes($this->prices->pricesFieldType($key)),
                $yes($handler instanceof PrefillableFieldTypeInterface),
                $yes($handler->isAllowedInsideRepeatableGroup()),
                $yes(! $handler->takesAnswers()),
            ];
        }
        $io->table(['Key', 'Handler', 'Price', 'Prefill', 'In group', 'Display only'], $rows);

        foreach ($this->sections as $section) {
            $section->render($io);
        }

        $io->section('Configuration (yiggle_hive)');
        $io->writeln(Yaml::dump($this->masked($this->config), 6, 2));

        return Command::SUCCESS;
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function masked(array $config): array
    {
        foreach ($config as $key => $value) {
            if (\is_array($value)) {
                /** @var array<string, mixed> $value */
                $config[$key] = $this->masked($value);
            } elseif (\in_array($key, ['api_key', 'secret'], true) && \is_string($value) && $value !== '') {
                $config[$key] = '******';
            }
        }

        return $config;
    }
}
