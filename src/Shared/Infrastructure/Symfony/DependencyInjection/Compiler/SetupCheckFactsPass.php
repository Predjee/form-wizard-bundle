<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Shared\Infrastructure\Symfony\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Shared\Application\Check\SetupCheckParameters;

/**
 * Records the framework configuration the setup checks need but that the compiled container does not expose: the
 * Messenger routing and the mailer DSNs (env placeholders stay unresolved until runtime).
 *
 * @internal
 */
final readonly class SetupCheckFactsPass implements CompilerPassInterface
{
    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        $container->setParameter(SetupCheckParameters::MESSENGER_ROUTING, $this->firstArgument($container, 'messenger.senders_locator'));
        $container->setParameter(SetupCheckParameters::MAILER_DSNS, $this->firstArgument($container, 'mailer.transports'));
    }

    /**
     * @return array<mixed>
     */
    private function firstArgument(ContainerBuilder $container, string $id): array
    {
        if (! $container->hasDefinition($id)) {
            return [];
        }

        $arguments = $container->getDefinition($id)->getArguments();
        $first = $arguments[0] ?? [];

        return \is_array($first) ? $first : [];
    }
}
