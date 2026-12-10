<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Infrastructure\Symfony\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Yiggle\Hive\Shared\Application\Check\SetupCheckParameters;
use Yiggle\Hive\Shared\Infrastructure\Compat\FormWizardNames;
use Yiggle\Hive\Shared\Infrastructure\Compat\OldTwigFunctionNames;

/**
 * Lets host configuration written against the names from before the rename keep working until 1.0, where Symfony
 * matches a class by the name as written instead of loading it: service ids for autowiring, event listeners and
 * Messenger routing. Attributes are handled where they are registered. Old service ids, parameters and tags
 * (`FormWizardNames::OLD_ID_PREFIX`) keep working too.
 *
 * @internal
 */
final readonly class FormWizardNamesPass implements CompilerPassInterface
{
    private const string EVENT_ALIASES = 'event_dispatcher.event_aliases';

    private const string SENDERS_LOCATOR = 'messenger.senders_locator';

    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        $this->aliasServiceIds($container);
        $this->aliasParameters($container);
        $this->forwardOldTags($container);
        $this->aliasEvents($container);
        $this->translateMessengerRouting($container);
        $this->resolveOldTwigFunctions($container);
    }

    private function resolveOldTwigFunctions(ContainerBuilder $container): void
    {
        if ($container->hasDefinition('twig') && $container->hasDefinition(OldTwigFunctionNames::class)) {
            $container->getDefinition('twig')->addMethodCall('registerUndefinedFunctionCallback', [new Reference(OldTwigFunctionNames::class)]);
        }
    }

    private function aliasServiceIds(ContainerBuilder $container): void
    {
        $ids = [...array_keys($container->getDefinitions()), ...array_keys($container->getAliases())];
        foreach ($ids as $id) {
            foreach ([...FormWizardNames::oldNames($id), ...array_filter([FormWizardNames::oldId($id)])] as $oldId) {
                if ($container->has($oldId)) {
                    continue;
                }

                $container->setAlias($oldId, $id)->setDeprecated(
                    'yiggle/hive-bundle',
                    '0.6',
                    'The "%alias_id%" service alias is deprecated, use "' . $id . '" instead; it will be removed in 1.0.',
                );
            }
        }
    }

    private function aliasParameters(ContainerBuilder $container): void
    {
        foreach ($container->getParameterBag()->all() as $name => $value) {
            $oldName = FormWizardNames::oldId($name);
            if ($oldName === null || $container->hasParameter($oldName)) {
                continue;
            }

            $container->setParameter($oldName, $value);
            $container->deprecateParameter(
                $oldName,
                'yiggle/hive-bundle',
                '0.6',
                'The "' . $oldName . '" parameter is deprecated, use "' . $name . '" instead; it will be removed in 1.0.',
            );
        }
    }

    /**
     * A host service tagged with an old tag name gets the current tag as well, so the bundle collects it.
     */
    private function forwardOldTags(ContainerBuilder $container): void
    {
        $oldTags = [];
        foreach ($container->findTags() as $oldTag) {
            $tag = FormWizardNames::newId($oldTag);
            if ($tag === null) {
                continue;
            }

            foreach ($container->findTaggedServiceIds($oldTag) as $id => $attributes) {
                $definition = $container->getDefinition($id);
                if ($definition->hasTag($tag)) {
                    continue;
                }

                foreach ($attributes as $attribute) {
                    $definition->addTag($tag, $attribute);
                }
            }

            $oldTags[] = $oldTag;
            trigger_deprecation('yiggle/hive-bundle', '0.6', 'The "%s" service tag is deprecated, use "%s" instead; it will be removed in 1.0.', $oldTag, $tag);
        }

        // The bundle records the old configuration key while prepending.
        /** @var list<string> $inUse */
        $inUse = $container->hasParameter(SetupCheckParameters::DEPRECATED_NAMES) ? $container->getParameter(SetupCheckParameters::DEPRECATED_NAMES) : [];
        $container->setParameter(SetupCheckParameters::DEPRECATED_NAMES, [...$inUse, ...$oldTags]);
    }

    private function aliasEvents(ContainerBuilder $container): void
    {
        /** @var array<string, string> $aliases */
        $aliases = $container->hasParameter(self::EVENT_ALIASES) ? $container->getParameter(self::EVENT_ALIASES) : [];
        foreach (self::eventClasses() as $event) {
            foreach (FormWizardNames::oldNames($event) as $oldName) {
                $aliases[$oldName] = $event;
            }
        }

        $container->setParameter(self::EVENT_ALIASES, $aliases);
    }

    private function translateMessengerRouting(ContainerBuilder $container): void
    {
        if (! $container->hasDefinition(self::SENDERS_LOCATOR)) {
            return;
        }

        $locator = $container->getDefinition(self::SENDERS_LOCATOR);
        $routing = $locator->getArgument(0);
        if (! \is_array($routing)) {
            return;
        }

        foreach ($routing as $message => $senders) {
            $newMessage = FormWizardNames::newName($message);
            if ($newMessage !== null && ! isset($routing[$newMessage])) {
                $routing[$newMessage] = $senders;
            }
        }

        $locator->replaceArgument(0, $routing);
    }

    /**
     * @return list<string>
     */
    private static function eventClasses(): array
    {
        $src = \dirname(__DIR__, 5);
        $classes = [];
        foreach (glob($src . '/*/Domain/Event/*.php') ?: [] as $file) {
            $classes[] = FormWizardNames::NEW_PREFIX . str_replace(['/', '.php'], ['\\', ''], substr($file, \strlen($src) + 1));
        }

        return $classes;
    }
}
