<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Admin;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAccessInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\FieldUsage;

/**
 * Guarded by the form permissions, not the submission ones: editors of a form need the counts without seeing answers.
 *
 * @internal
 */
final class FieldUsageAdminController extends AbstractController implements SecuredControllerInterface
{
    public function __construct(
        private readonly WizardFormRepositoryInterface $forms,
        private readonly FieldUsage $usage,
        private readonly FormAccessInterface $formAccess,
    ) {
    }

    #[Route('/admin/api/fw/forms/{id}/field-usage', name: 'fw_admin_field_usage', methods: ['GET'])]
    public function __invoke(string $id): JsonResponse
    {
        $this->formAccess->isGranted($id, FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::VIEW) || throw new AccessDeniedHttpException();
        $form = $this->forms->findWithStructure($id);
        if (! $form) {
            return new JsonResponse([
                'message' => 'Not found',
            ], 404);
        }

        return new JsonResponse($this->usage->of($form));
    }

    #[\Override]
    public function getSecurityContext(): string
    {
        return FormAdminPermissions::SECURITY_CONTEXT;
    }

    #[\Override]
    public function getLocale(Request $request): ?string
    {
        return null;
    }
}
