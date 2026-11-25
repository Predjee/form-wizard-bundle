<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Shared\Infrastructure\Symfony\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Resolves the aggregate root interfaces to the configured models (`yiggle_form_wizard.objects`).
 *
 * @internal
 */
final readonly class ResolveTargetEntitiesPass implements CompilerPassInterface
{
    public const string PARAMETER = 'yiggle_form_wizard.objects.resolve_target_entities';

    private const string LISTENER = 'doctrine.orm.listeners.resolve_target_entity';

    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        if (! $container->hasDefinition(self::LISTENER) || ! $container->hasParameter(self::PARAMETER)) {
            return;
        }

        /** @var array<class-string, class-string> $targets */
        $targets = $container->getParameter(self::PARAMETER);
        $listener = $container->getDefinition(self::LISTENER);
        foreach ($targets as $interface => $model) {
            $listener->addMethodCall('addResolveTargetEntity', [$interface, $model, []]);
        }
    }
}
