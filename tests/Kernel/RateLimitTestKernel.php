<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Kernel;

use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * One finished wizard per connection; the time check stays off so tests can finish at once.
 */
final class RateLimitTestKernel extends MinimalTestKernel
{
    public const int MAX_COMPLETIONS = 1;

    #[\Override]
    public function getCacheDir(): string
    {
        return parent::getCacheDir() . '_rate_limit';
    }

    #[\Override]
    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        parent::configureContainer($container, $loader);

        $container->loadFromExtension($this->configurationKey(), [
            'spam_protection' => [
                'max_completions' => self::MAX_COMPLETIONS,
            ],
        ]);
    }
}
