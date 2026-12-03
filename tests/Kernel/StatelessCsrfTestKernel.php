<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Kernel;

use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Forms use Symfony's stateless `submit` CSRF token, as in the Symfony 7.2+ recipe.
 */
final class StatelessCsrfTestKernel extends MinimalTestKernel
{
    #[\Override]
    public function getCacheDir(): string
    {
        return parent::getCacheDir() . '_stateless_csrf';
    }

    #[\Override]
    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        parent::configureContainer($container, $loader);

        $container->loadFromExtension('framework', [
            'csrf_protection' => [
                'stateless_token_ids' => ['submit'],
            ],
            'form' => [
                'csrf_protection' => [
                    'token_id' => 'submit',
                ],
            ],
        ]);
    }
}
