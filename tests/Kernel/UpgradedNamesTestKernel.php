<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Kernel;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Sulu\Messenger\Infrastructure\Symfony\HttpKernel\SuluMessengerBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Yiggle\FormWizardBundle\YiggleFormWizardBundle;
use Yiggle\Hive\Tests\Fixtures\Extension\Upgraded\UpgradedNamedFieldTypeHandler;
use Yiggle\Hive\Tests\Fixtures\Extension\Upgraded\UpgradedNamedPaymentProvider;
use Yiggle\Hive\Tests\Fixtures\Extension\Upgraded\UpgradedNamedSubmissionListener;

/**
 * A host that still registers the bundle and its extensions under the names from before the rename to Yiggle Hive.
 */
final class UpgradedNamesTestKernel extends MinimalTestKernel
{
    #[\Override]
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new DoctrineBundle();
        yield new SuluMessengerBundle();
        yield new YiggleFormWizardBundle();
    }

    #[\Override]
    public function getCacheDir(): string
    {
        return parent::getCacheDir() . '_upgraded_names';
    }

    #[\Override]
    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        parent::configureContainer($container, $loader);

        foreach ([UpgradedNamedFieldTypeHandler::class, UpgradedNamedPaymentProvider::class, UpgradedNamedSubmissionListener::class] as $class) {
            $container->setDefinition($class, new Definition($class))
                ->setAutoconfigured(true)
                ->setAutowired(true)
                ->setPublic(true);
        }
    }
}
