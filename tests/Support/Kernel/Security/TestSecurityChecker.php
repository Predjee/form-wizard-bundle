<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Kernel\Security;

use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class TestSecurityChecker implements SecurityCheckerInterface
{
    private ?string $deniedContext = null;

    private ?string $deniedPermission = null;

    public function deny(string $context, string $permission): void
    {
        $this->deniedContext = $context;
        $this->deniedPermission = $permission;
    }

    #[\Override]
    public function checkPermission(mixed $subject, $permission): bool
    {
        if (
            $subject instanceof SecurityCondition
            && $subject->getSecurityContext() === $this->deniedContext
            && $permission === $this->deniedPermission
        ) {
            throw new AccessDeniedHttpException();
        }

        return true;
    }

    #[\Override]
    public function hasPermission(mixed $subject, $permission): bool
    {
        return ! (
            $subject instanceof SecurityCondition
            && $subject->getSecurityContext() === $this->deniedContext
            && $permission === $this->deniedPermission
        );
    }
}
