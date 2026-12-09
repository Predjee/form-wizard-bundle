<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\OptionSource;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Service\ServiceProviderInterface;
use Yiggle\Hive\Form\Domain\Model\WizardField;

/**
 * Option sources by key, and the checked options a field with a source gets. A source that fails or returns
 * something else than unique {@see SourceOption}s offers nothing, so a misbehaving catalogue cannot reach a form.
 *
 * @internal
 */
final class OptionSourceRegistry implements ResetInterface
{
    /**
     * @var array<string, list<SourceOption>>
     */
    private array $options = [];

    /**
     * @param ServiceProviderInterface<OptionSourceInterface> $sources
     */
    public function __construct(
        #[AutowireLocator(AsOptionSource::TAG, indexAttribute: 'key')]
        private readonly ServiceProviderInterface $sources = new ServiceLocator([]),
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function has(string $key): bool
    {
        return $this->sources->has($key);
    }

    /**
     * Label translation keys by source key.
     *
     * @return array<string, string>
     */
    public function labels(): array
    {
        $labels = [];
        foreach (array_keys($this->sources->getProvidedServices()) as $key) {
            $labels[$key] = $this->sources->get($key)->label();
        }

        return $labels;
    }

    /**
     * @return list<SourceOption>
     */
    public function options(string $key): array
    {
        return $this->options[$key] ??= $this->load($key);
    }

    /**
     * Gives a field with a source that source's options, in the shape of the editor's own options.
     */
    public function applyTo(WizardField $field): void
    {
        $key = $field->getOptionSource();
        if ($key === null) {
            return;
        }

        $field->useSourcedOptions(array_map(static fn (SourceOption $option): array => [
            'label' => $option->label,
            'value' => $option->value,
            'price' => \sprintf('%d.%02d', intdiv($option->unitCents, 100), $option->unitCents % 100),
            'priceCents' => $option->unitCents,
            'taxCategory' => $option->taxCategory?->value,
            'supplyKind' => $option->supplyKind?->value,
            'itemReference' => $option->itemReference,
        ], $this->options($key)));
    }

    #[\Override]
    public function reset(): void
    {
        $this->options = [];
    }

    /**
     * @return list<SourceOption>
     */
    private function load(string $key): array
    {
        if (! $this->sources->has($key)) {
            return [];
        }

        try {
            $options = $this->sources->get($key)->options();
        } catch (\Throwable $exception) {
            $this->logger->error('Option source "{source}" failed; its fields offer no options.', [
                'source' => $key,
                'exception' => $exception,
            ]);

            return [];
        }

        $seen = [];
        foreach ($options as $option) {
            // The interface promises SourceOptions, but a source is host code and PHP does not check list contents.
            if (! $option instanceof SourceOption || isset($seen[$option->value])) {
                $this->logger->error('Option source "{source}" returned an option that is not a SourceOption or a value twice; its fields offer no options.', [
                    'source' => $key,
                ]);

                return [];
            }
            $seen[$option->value] = true;
        }

        return array_values($options);
    }
}
