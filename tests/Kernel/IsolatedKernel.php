<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Kernel;

use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Boots a kernel outside KernelTestCase and leaves the PHP exception handler stack as it found it.
 *
 * FrameworkBundle registers Symfony's ErrorHandler on boot; on some supported versions shutting the kernel down
 * does not remove it, which PHPUnit reports as a risky test.
 */
final class IsolatedKernel
{
    /**
     * @template T
     *
     * @param callable(KernelInterface): T $callback
     *
     * @return T
     */
    public static function run(KernelInterface $kernel, callable $callback): mixed
    {
        $before = self::currentExceptionHandler();
        $kernel->boot();

        try {
            return $callback($kernel);
        } finally {
            $kernel->shutdown();

            while (self::currentExceptionHandler() !== $before && self::currentExceptionHandler() !== null) {
                restore_exception_handler();
            }
        }
    }

    private static function currentExceptionHandler(): ?callable
    {
        $handler = set_exception_handler(null);
        restore_exception_handler();

        return $handler;
    }
}
