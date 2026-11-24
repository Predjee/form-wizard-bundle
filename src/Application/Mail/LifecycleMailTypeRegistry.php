<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Mail;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\FormWizardBundle\Domain\Notification\LifecycleMailTypeInterface;

final class LifecycleMailTypeRegistry
{
    /**
     * @var array<string, LifecycleMailTypeInterface>|null
     */
    private ?array $types = null;

    /**
     * @param iterable<LifecycleMailTypeProviderInterface> $providers
     */
    public function __construct(
        #[AutowireIterator(LifecycleMailTypeProviderInterface::TAG)]
        private readonly iterable $providers = [],
    ) {
    }

    public function get(string $key): ?LifecycleMailTypeInterface
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * @return array<string, LifecycleMailTypeInterface>
     */
    public function all(): array
    {
        if ($this->types !== null) {
            return $this->types;
        }

        $types = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->mailTypes() as $type) {
                if (isset($types[$type->key()])) {
                    throw new \LogicException(sprintf('Lifecycle mail type "%s" is registered twice.', $type->key()));
                }
                $types[$type->key()] = $type;
            }
        }

        return $this->types = $types;
    }
}
