<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\FieldType;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;

/**
 * Fails the container build for a field type that cannot render on the website, instead of the first visitor.
 *
 * @internal
 */
final readonly class WebsitePartPass implements CompilerPassInterface
{
    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        $rendered = [];
        foreach ($container->findTaggedServiceIds(WebsiteFieldTypeInterface::TAG) as $tags) {
            foreach ($tags as $tag) {
                $rendered[] = $tag['key'] ?? null;
            }
        }

        foreach ($container->findTaggedServiceIds(AsFieldType::TAG) as $id => $tags) {
            foreach ($tags as $tag) {
                $key = $tag['key'] ?? null;
                if (! \in_array($key, $rendered, true)) {
                    throw new \LogicException(\sprintf('Field type "%s" (%s) does not implement %s, so the website cannot render it.', \is_string($key) ? $key : '?', $id, WebsiteFieldTypeInterface::class));
                }
            }
        }
    }
}
