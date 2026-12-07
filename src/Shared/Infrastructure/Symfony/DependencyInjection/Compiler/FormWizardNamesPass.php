<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Infrastructure\Symfony\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Shared\Infrastructure\Compat\FormWizardNames;

/**
 * Lets host configuration written against the names from before the rename keep working until 2.0, where Symfony
 * matches a class by the name as written instead of loading it: service ids for autowiring, event listeners and
 * Messenger routing. Attributes are handled where they are registered.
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
        $this->aliasEvents($container);
        $this->translateMessengerRouting($container);
    }

    private function aliasServiceIds(ContainerBuilder $container): void
    {
        $ids = [...array_keys($container->getDefinitions()), ...array_keys($container->getAliases())];
        foreach ($ids as $id) {
            foreach (FormWizardNames::oldNames($id) as $oldId) {
                if ($container->has($oldId)) {
                    continue;
                }

                $container->setAlias($oldId, $id)->setDeprecated(
                    'yiggle/hive-bundle',
                    '0.6',
                    'The "%alias_id%" service alias is deprecated, use "' . $id . '" instead; it will be removed in 2.0.',
                );
            }
        }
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
