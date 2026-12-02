<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsAccessInterface;

/**
 * @internal
 */
final readonly class SuluFormSettingsAccess implements FormSettingsAccessInterface
{
    public function __construct(
        private SecurityCheckerInterface $securityChecker,
    ) {
    }

    #[\Override]
    public function canView(string $securityContext): bool
    {
        return $this->securityChecker->hasPermission($securityContext, PermissionTypes::VIEW);
    }

    // Sulu lets a role tick edit without view; editing values one cannot see is not allowed.
    #[\Override]
    public function canEdit(string $securityContext): bool
    {
        return $this->canView($securityContext)
            && $this->securityChecker->hasPermission($securityContext, PermissionTypes::EDIT);
    }
}
