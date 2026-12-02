<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Form;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsAccessInterface;

final readonly class FixedSettingsAccess implements FormSettingsAccessInterface
{
    /**
     * @param list<string> $viewable contexts the user may view; null grants all
     * @param list<string> $editable contexts the user may edit; null grants all
     */
    public function __construct(
        private ?array $viewable = null,
        private ?array $editable = null,
    ) {
    }

    #[\Override]
    public function canView(string $securityContext): bool
    {
        return $this->viewable === null || \in_array($securityContext, $this->viewable, true);
    }

    #[\Override]
    public function canEdit(string $securityContext): bool
    {
        return $this->canView($securityContext)
            && ($this->editable === null || \in_array($securityContext, $this->editable, true));
    }
}
