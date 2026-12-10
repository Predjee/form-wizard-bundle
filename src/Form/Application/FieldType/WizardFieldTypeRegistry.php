<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\FieldType;

use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Contracts\Service\ServiceProviderInterface;
use Yiggle\Hive\Form\Domain\FieldType\AsWizardFieldType;
use Yiggle\Hive\Form\Domain\FieldType\DisplayOnlyFieldTypeInterface;
use Yiggle\Hive\Form\Domain\FieldType\WizardFieldTypeHandlerInterface;
use Yiggle\Hive\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;

/**
 * @internal Field type handlers by key, instantiated on first use.
 */
final readonly class WizardFieldTypeRegistry implements WizardFieldTypeRegistryInterface
{
    /**
     * @param ServiceProviderInterface<WizardFieldTypeHandlerInterface> $handlers
     */
    public function __construct(
        #[AutowireLocator(AsWizardFieldType::TAG, indexAttribute: 'key')]
        private ServiceProviderInterface $handlers,
    ) {
    }

    /**
     * @return array<string, WizardFieldTypeHandlerInterface>
     */
    #[\Override]
    public function all(): array
    {
        $handlers = [];
        foreach (array_keys($this->handlers->getProvidedServices()) as $key) {
            $handlers[$key] = $this->handlers->get($key);
        }

        return $handlers;
    }

    #[\Override]
    public function takesAnswers(string $key): bool
    {
        return ! ($this->has($key) && $this->get($key) instanceof DisplayOnlyFieldTypeInterface);
    }

    #[\Override]
    public function get(string $key): WizardFieldTypeHandlerInterface
    {
        if (! $this->handlers->has($key)) {
            throw new \InvalidArgumentException(\sprintf('Unknown wizard field type key "%s"', $key));
        }

        return $this->handlers->get($key);
    }

    #[\Override]
    public function has(string $key): bool
    {
        return $this->handlers->has($key);
    }
}
