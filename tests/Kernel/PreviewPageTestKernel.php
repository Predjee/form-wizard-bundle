<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Kernel;

use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Submission\UserInterface\Preview\PreviewPageResolverInterface;
use Yiggle\FormWizardBundle\Tests\Fixtures\Preview\FixedPreviewPageResolver;

/**
 * Renders the form preview inside the website page template of a webspace.
 */
final class PreviewPageTestKernel extends MinimalTestKernel
{
    #[\Override]
    public function getCacheDir(): string
    {
        return parent::getCacheDir() . '_preview_page';
    }

    #[\Override]
    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        parent::configureContainer($container, $loader);

        $container->register(PreviewPageResolverInterface::class, FixedPreviewPageResolver::class)
            ->setArgument('$template', 'pages/default.html.twig');
    }
}
