<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Symfony\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;

/**
 * Fails the build when two settings sections share a key or a payload key (ADR 016). Runs after decoration, so a
 * decorator that replaces a bundle section is checked instead of the section it replaces.
 *
 * @internal
 */
final readonly class SettingsSectionKeysPass implements CompilerPassInterface
{
    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        $keys = [];
        $payloadKeys = [];
        foreach (array_keys($container->findTaggedServiceIds(FormSettingsSectionInterface::TAG)) as $serviceId) {
            $definition = $container->getDefinition($serviceId);
            if ($definition->isAbstract()) {
                continue;
            }

            $class = $container->getParameterBag()->resolveValue($definition->getClass() ?? $serviceId);
            if (! \is_string($class) || ! is_subclass_of($class, FormSettingsSectionInterface::class)) {
                throw new InvalidArgumentException(\sprintf('Service "%s" is tagged "%s" but does not implement %s.', $serviceId, FormSettingsSectionInterface::TAG, FormSettingsSectionInterface::class));
            }

            $key = $class::key();
            if (isset($keys[$key])) {
                throw new InvalidArgumentException(\sprintf('Settings sections "%s" and "%s" both use the key "%s".', $keys[$key], $serviceId, $key));
            }
            $keys[$key] = $serviceId;

            foreach ($class::payloadKeys() as $payloadKey) {
                if (isset($payloadKeys[$payloadKey])) {
                    throw new InvalidArgumentException(\sprintf('Settings sections "%s" and "%s" both claim the payload key "%s".', $payloadKeys[$payloadKey], $serviceId, $payloadKey));
                }
                $payloadKeys[$payloadKey] = $serviceId;
            }
        }
    }
}
