<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Shared\Infrastructure\Symfony\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

/**
 * @internal Fails the container build when two services of a plugin tag share a key, or one has none. Symfony's
 *           service locators would otherwise keep one of them silently.
 */
final readonly class UniqueTaggedKeysPass implements CompilerPassInterface
{
    /**
     * @param array<string, string> $keyAttributes tag name => tag attribute holding the key
     */
    public function __construct(
        private array $keyAttributes,
    ) {
    }

    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        foreach ($this->keyAttributes as $tag => $attribute) {
            $owners = [];
            foreach ($container->findTaggedServiceIds($tag) as $serviceId => $tags) {
                if ($container->getDefinition($serviceId)->isAbstract()) {
                    continue;
                }

                foreach ($tags as $tagAttributes) {
                    $key = $tagAttributes[$attribute] ?? null;
                    if (! \is_string($key) || $key === '') {
                        throw new InvalidArgumentException(\sprintf('Service "%s" is tagged "%s" without a "%s".', $serviceId, $tag, $attribute));
                    }
                    if (isset($owners[$key])) {
                        throw new InvalidArgumentException(\sprintf('Services "%s" and "%s" both register %s "%s" for tag "%s".', $owners[$key], $serviceId, $attribute, $key, $tag));
                    }
                    $owners[$key] = $serviceId;
                }
            }
        }
    }
}
