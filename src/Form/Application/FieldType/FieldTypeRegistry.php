<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\FieldType;

use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Contracts\Service\ServiceProviderInterface;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeHandlerInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;

/**
 * @internal Field type handlers by key, instantiated on first use.
 */
final readonly class FieldTypeRegistry implements FieldTypeRegistryInterface
{
    /**
     * @param ServiceProviderInterface<FieldTypeHandlerInterface> $handlers
     * @param ServiceProviderInterface<object> $parts every part by `<tag> <key>`
     */
    public function __construct(
        #[AutowireLocator(AsFieldType::TAG, indexAttribute: 'key')]
        private ServiceProviderInterface $handlers,
        #[AutowireLocator(AsFieldType::PART_TAG, indexAttribute: 'part')]
        private ServiceProviderInterface $parts = new ServiceLocator([]),
    ) {
    }

    #[\Override]
    public function hasPart(string $tag, string $key): bool
    {
        return $this->parts->has(AsFieldType::partId($tag, $key));
    }

    /**
     * @return array<string, FieldTypeHandlerInterface>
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
        return ! $this->has($key) || $this->get($key)->takesAnswers();
    }

    #[\Override]
    public function get(string $key): FieldTypeHandlerInterface
    {
        if (! $this->handlers->has($key)) {
            throw new \InvalidArgumentException(\sprintf('Unknown field type key "%s"', $key));
        }

        return $this->handlers->get($key);
    }

    #[\Override]
    public function has(string $key): bool
    {
        return $this->handlers->has($key);
    }
}
