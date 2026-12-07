<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Kernel\Security;

use Sulu\Component\Security\Authorization\SecurityCondition;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Form\Domain\Model\WizardForm;

/**
 * `SuluFormAccess` without Sulu's access control table, which the test kernel does not map.
 */
final readonly class TestFormAccess implements FormAccessInterface
{
    public function __construct(
        private TestSecurityChecker $securityChecker,
    ) {
    }

    #[\Override]
    public function isGranted(string $formUuid, string $securityContext, string $permission): bool
    {
        return $this->securityChecker->hasPermission(
            new SecurityCondition($securityContext, null, WizardForm::class, $formUuid),
            $permission,
        );
    }

    #[\Override]
    public function deniedFormUuids(string $securityContext, string $permission): array
    {
        return $this->securityChecker->deniedObjectIds();
    }
}
