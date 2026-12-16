<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Kernel;

use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Submission\Application\Security\CaptchaVerifierInterface;
use Yiggle\Hive\Tests\Fixtures\Captcha\FakeCaptchaVerifier;

/**
 * Without calling out to Turnstile.
 */
final class CaptchaTestKernel extends MinimalTestKernel
{
    #[\Override]
    public function getCacheDir(): string
    {
        return parent::getCacheDir() . '_captcha';
    }

    #[\Override]
    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        parent::configureContainer($container, $loader);

        $container->register(FakeCaptchaVerifier::class);
        $container->setAlias(CaptchaVerifierInterface::class, FakeCaptchaVerifier::class);
    }
}
