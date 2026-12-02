<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Symfony\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminFormInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListInterface;

/**
 * Fails the build when two admin lists or two admin forms share a key (ADR 016); the service locator would keep
 * one of them silently. Runs after decoration, so a decorator that replaces a bundle list is checked instead.
 *
 * @internal
 */
final readonly class AdminMetadataKeysPass implements CompilerPassInterface
{
    private const array INTERFACES = [
        AdminListInterface::TAG => AdminListInterface::class,
        AdminFormInterface::TAG => AdminFormInterface::class,
    ];

    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        foreach (self::INTERFACES as $tag => $interface) {
            $owners = [];
            foreach (array_keys($container->findTaggedServiceIds($tag)) as $serviceId) {
                $definition = $container->getDefinition($serviceId);
                if ($definition->isAbstract()) {
                    continue;
                }

                $class = $container->getParameterBag()->resolveValue($definition->getClass() ?? $serviceId);
                if (! \is_string($class) || ! is_subclass_of($class, $interface)) {
                    throw new InvalidArgumentException(\sprintf('Service "%s" is tagged "%s" but does not implement %s.', $serviceId, $tag, $interface));
                }

                $key = $class::key();
                if (isset($owners[$key])) {
                    throw new InvalidArgumentException(\sprintf('Services "%s" and "%s" both use the key "%s".', $owners[$key], $serviceId, $key));
                }
                $owners[$key] = $serviceId;
            }
        }
    }
}
