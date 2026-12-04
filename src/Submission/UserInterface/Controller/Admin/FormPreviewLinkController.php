<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Admin;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAccessInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Website\FormPreviewController;
use Yiggle\FormWizardBundle\Submission\UserInterface\Preview\FormPreviewAccess;

/**
 * Hands an editor a short-lived signed link to the website preview of a form.
 *
 * The path is built by hand: the admin kernel does not load the website routes, and Sulu serves both on one host.
 *
 * @internal
 */
#[Route('/admin/api/fw/forms/{id}/preview-link', name: 'fw_admin_form_preview_link', methods: ['GET'])]
final class FormPreviewLinkController extends AbstractController implements SecuredControllerInterface
{
    public function __construct(
        private readonly WizardFormRepositoryInterface $forms,
        private readonly FormPreviewAccess $access,
        #[Autowire(service: 'yiggle_form_wizard.uri_signer')]
        private readonly UriSigner $uriSigner,
        private readonly FormAccessInterface $formAccess,
    ) {
    }

    public function __invoke(Request $request, string $id): JsonResponse
    {
        $this->formAccess->isGranted($id, FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::VIEW) || throw new AccessDeniedHttpException();
        $form = $this->forms->findByUuid($id) ?? throw new NotFoundHttpException();
        $url = $request->getSchemeAndHttpHost() . FormPreviewController::PATH . rawurlencode($form->getUuid());

        $response = new JsonResponse([
            'url' => $this->uriSigner->sign($url, $this->access->linkExpiresAt()),
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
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
