<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

/**
 * Permissions an editor has on one form (ADR 006). A form without permissions of its own follows the security context;
 * a form with them restricts every context to what the editor's roles may do on that form.
 *
 * @internal
 */
interface FormAccessInterface
{
    public function isGranted(string $formUuid, string $securityContext, string $permission): bool;

    /**
     * The forms with permissions of their own on which the current editor lacks the permission, for list queries.
     *
     * @return list<string>
     */
    public function deniedFormUuids(string $securityContext, string $permission): array;
}
