<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\UserInterface\Controller\Admin;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Form\Application\Admin\FormAdminPermissions;
use Yiggle\Hive\Form\Application\Admin\Overview\FormOverview;
use Yiggle\Hive\Form\Domain\Repository\WizardFormRepositoryInterface;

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

    #[Route('/admin/api/hive/forms/{id}/overview', name: 'hive_admin_form_overview', methods: ['GET'])]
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
