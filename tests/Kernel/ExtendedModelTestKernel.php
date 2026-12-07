<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Kernel;

use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Tests\Fixtures\Extension\CostCenterSection;
use Yiggle\Hive\Tests\Fixtures\Extension\Entity\ExtendedWizardForm;
use Yiggle\Hive\Tests\Fixtures\Extension\Entity\ExtendedWizardSubmission;

/**
 * Configures host entities that extend both aggregate roots, the way a host application does.
 */
final class ExtendedModelTestKernel extends MinimalTestKernel
{
    #[\Override]
    public function getCacheDir(): string
    {
        return parent::getCacheDir() . '_extended';
    }

    #[\Override]
    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        parent::configureContainer($container, $loader);

        $container->loadFromExtension('yiggle_form_wizard', [
            'objects' => [
                'form' => [
                    'model' => ExtendedWizardForm::class,
                ],
                'submission' => [
                    'model' => ExtendedWizardSubmission::class,
                ],
            ],
        ]);

        $container->loadFromExtension('doctrine', [
            'orm' => [
                'mappings' => [
                    'ExtensionFixtures' => [
                        'is_bundle' => false,
                        'type' => 'attribute',
                        'dir' => dirname(__DIR__) . '/Fixtures/Extension/Entity',
                        'prefix' => 'Yiggle\Hive\Tests\Fixtures\Extension\Entity',
                    ],
                ],
            ],
        ]);

        $container->register(CostCenterSection::class)
            ->addTag(FormSettingsSectionInterface::TAG);
    }
}
