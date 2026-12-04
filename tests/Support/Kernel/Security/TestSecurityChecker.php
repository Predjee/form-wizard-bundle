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

    /**
     * @var list<string>
     */
    private array $deniedObjectIds = [];

    public function deny(string $context, string $permission): void
    {
        $this->deniedContext = $context;
        $this->deniedPermission = $permission;
    }

    /**
     * Like a role without any permission on the object, which restricts every security context.
     */
    public function denyObject(string $objectId): void
    {
        $this->deniedObjectIds[] = $objectId;
    }

    /**
     * @return list<string>
     */
    public function deniedObjectIds(): array
    {
        return $this->deniedObjectIds;
    }

    #[\Override]
    public function checkPermission(mixed $subject, $permission): bool
    {
        if (! $this->hasPermission($subject, $permission)) {
            throw new AccessDeniedHttpException();
        }

        return true;
    }

    #[\Override]
    public function hasPermission(mixed $subject, $permission): bool
    {
        // Sulu's checker takes a context name as well as a condition.
        $context = $subject instanceof SecurityCondition ? $subject->getSecurityContext() : $subject;
        if ($subject instanceof SecurityCondition && \in_array((string) $subject->getObjectId(), $this->deniedObjectIds, true)) {
            return false;
        }

        return ! ($context === $this->deniedContext && $permission === $this->deniedPermission);
    }
}
