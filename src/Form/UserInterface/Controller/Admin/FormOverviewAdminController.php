<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\UserInterface\Controller\Admin;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAccessInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Form\Application\Admin\Overview\FormOverview;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;

/**
 * The form overview tab (ADR 017). Guarded by the form permissions; each block and warning checks its own.
 *
 * @internal
 */
final class FormOverviewAdminController extends AbstractController implements SecuredControllerInterface
{
    public function __construct(
        private readonly WizardFormRepositoryInterface $forms,
        private readonly FormOverview $overview,
        private readonly FormAccessInterface $formAccess,
    ) {
    }

    #[Route('/admin/api/fw/forms/{id}/overview', name: 'fw_admin_form_overview', methods: ['GET'])]
    public function __invoke(string $id): JsonResponse
    {
        $this->formAccess->isGranted($id, FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::VIEW) || throw new AccessDeniedHttpException();
        $form = $this->forms->findWithStructure($id);
        if (! $form) {
            return new JsonResponse([
                'message' => 'Not found',
            ], 404);
        }

        return new JsonResponse($this->overview->of($form));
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
