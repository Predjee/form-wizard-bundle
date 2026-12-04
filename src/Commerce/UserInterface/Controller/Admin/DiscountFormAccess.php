<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\UserInterface\Controller\Admin;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAccessInterface;

/**
 * Per-form permissions on discount codes and series (ADR 006): one limited to forms needs the permission on every one
 * of them; one valid for every form is governed by the payment security context alone.
 *
 * @internal
 */
final readonly class DiscountFormAccess
{
    public function __construct(
        private FormAccessInterface $formAccess,
    ) {
    }

    /**
     * @return list<string>
     */
    public function deniedForms(string $permission): array
    {
        return $this->formAccess->deniedFormUuids(CommerceAdminKeys::SECURITY_CONTEXT, $permission);
    }

    /**
     * @param list<string> $forms
     */
    public function require(array $forms, string $permission): void
    {
        foreach ($forms as $formUuid) {
            $this->formAccess->isGranted($formUuid, CommerceAdminKeys::SECURITY_CONTEXT, $permission) || throw new AccessDeniedHttpException();
        }
    }

    /**
     * The forms an editor sends in a create or update payload, unvalidated: the data mapper validates them afterwards.
     *
     * @param array<mixed> $payload
     * @return list<string>
     */
    public static function payloadForms(array $payload): array
    {
        $forms = $payload['forms'] ?? null;

        return \is_array($forms) ? array_values(array_filter($forms, \is_string(...))) : [];
    }
}
