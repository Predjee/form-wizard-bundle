<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Kernel;

use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\Legacy\LegacyNamedFieldTypeHandler;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\Legacy\LegacyNamedPaymentProvider;

/**
 * Registers host extensions that still use the 0.5 class names, as a host's autoconfigured services would.
 */
final class LegacyNamesTestKernel extends MinimalTestKernel
{
    #[\Override]
    public function getCacheDir(): string
    {
        return parent::getCacheDir() . '_legacy_names';
    }

    #[\Override]
    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        parent::configureContainer($container, $loader);

        foreach ([LegacyNamedFieldTypeHandler::class, LegacyNamedPaymentProvider::class] as $class) {
            $container->setDefinition($class, new Definition($class))->setAutoconfigured(true);
        }
    }
}
