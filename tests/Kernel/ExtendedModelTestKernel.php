<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Kernel;

use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAdminSectionInterface;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\CostCenterAdminSection;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\Entity\ExtendedWizardForm;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\Entity\ExtendedWizardSubmission;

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
                        'prefix' => 'Yiggle\FormWizardBundle\Tests\Fixtures\Extension\Entity',
                    ],
                ],
            ],
        ]);

        $container->register(CostCenterAdminSection::class)
            ->addTag(WizardFormAdminSectionInterface::TAG);
    }
}
