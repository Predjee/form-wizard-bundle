<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Yaml\Yaml;
use Yiggle\FormWizardBundle\Application\Commerce\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\DisplayOnlyFieldTypeInterface;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\PrefillableFieldTypeInterface;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\PriceAwareFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\WizardNotifierInterface;

/**
 * @internal
 */
#[AsCommand(name: 'debug:form-wizard', description: 'Show the registered field types, payment providers, notifiers and the current configuration.')]
final class DebugFormWizardCommand extends Command
{
    /**
     * @param iterable<WizardNotifierInterface> $notifiers
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly WizardFieldTypeRegistryInterface $fieldTypes,
        #[AutowireIterator('yiggle_form_wizard.wizard_notifier')]
        private readonly iterable $notifiers,
        #[Autowire(param: 'yiggle_form_wizard.config')]
        private readonly array $config,
        private readonly ?PaymentProviderRegistryInterface $paymentProviders = null,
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
                $yes($handler instanceof PriceAwareFieldTypeHandlerInterface),
                $yes($handler instanceof PrefillableFieldTypeInterface),
                $yes($handler->isAllowedInsideRepeatableGroup()),
                $yes($handler instanceof DisplayOnlyFieldTypeInterface),
            ];
        }
        $io->table(['Key', 'Handler', 'Price', 'Prefill', 'In group', 'Display only'], $rows);

        if ($this->paymentProviders !== null) {
            $io->section('Payment providers');
            $enabled = $this->paymentProviders->enabled();
            $rows = [];
            foreach ($this->paymentProviders->all() as $alias => $provider) {
                $rows[] = [$alias, $provider::class, $yes(isset($enabled[$alias]))];
            }
            $io->table(['Alias', 'Class', 'Enabled'], $rows);
        }

        $io->section('Notifiers');
        $io->listing(array_map(static fn (WizardNotifierInterface $notifier): string => $notifier::class, [...$this->notifiers]));

        $io->section('Configuration (yiggle_form_wizard)');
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
