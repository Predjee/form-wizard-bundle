<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Symfony;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Commerce\Application\OrderLine\AsOrderLineSource;
use Yiggle\FormWizardBundle\Commerce\Application\OrderLine\OrderLineSourceRegistry;

/**
 * Records the form kind of every order line source, so the registry only calls the sources of a form's kind.
 *
 * @internal
 */
final readonly class OrderLineSourceKindsPass implements CompilerPassInterface
{
    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        $kinds = [];
        foreach ($container->findTaggedServiceIds(AsOrderLineSource::TAG) as $id => $tags) {
            foreach ($tags as $tag) {
                if (! \is_string($tag['key'] ?? null) || ! \is_string($tag['kind'] ?? null)) {
                    throw new \LogicException(\sprintf('Order line source "%s" needs a key and a kind on its "%s" tag.', $id, AsOrderLineSource::TAG));
                }
                $kinds[$tag['key']] = $tag['kind'];
            }
        }

        $container->setParameter(OrderLineSourceRegistry::KINDS_PARAMETER, $kinds);
    }
}
