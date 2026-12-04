<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Kernel;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final readonly class RemoveServicesPass implements CompilerPassInterface
{
    /**
     * @param list<string> $ids
     */
    public function __construct(
        private array $ids,
    ) {
    }

    public function process(ContainerBuilder $container): void
    {
        foreach ($this->ids as $id) {
            $container->removeDefinition($id);
        }
    }
}
