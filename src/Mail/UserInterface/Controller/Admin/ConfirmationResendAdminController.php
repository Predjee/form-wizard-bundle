<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\UserInterface\Controller\Admin;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAccessInterface;
use Yiggle\FormWizardBundle\Mail\Application\Confirmation\ConfirmationResender;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * @internal Sends a submission's confirmation again from the submissions list (EDIT on submissions).
 */
final class ConfirmationResendAdminController extends AbstractController implements SecuredControllerInterface
{
    public function __construct(
        private readonly WizardSubmissionRepositoryInterface $submissions,
        private readonly ConfirmationResender $resender,
        private readonly TranslatorInterface $translator,
        private readonly FormAccessInterface $formAccess,
    ) {
    }

    #[Route('/admin/api/fw/submissions/{uuid}/resend-confirmation', name: 'fw_submissions_resend_confirmation', methods: ['POST'])]
    public function resendConfirmation(string $uuid, Request $request): JsonResponse
    {
        $submission = $this->submissions->findByUuid($uuid) ?? throw new NotFoundHttpException();
        $this->formAccess->isGranted($submission->getForm()->getUuid(), SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT) || throw new AccessDeniedHttpException();
        $result = $this->resender->resend($submission);

        return new JsonResponse([
            'result' => $result->value,
            'message' => $this->translator->trans('yiggle_form_wizard.submission.inbox.resend.' . $result->value, [], 'admin', $request->getLocale()),
        ], $result->isSent() ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    #[\Override]
    public function getSecurityContext(): string
    {
        return SubmissionAdminKeys::SECURITY_CONTEXT;
    }

    #[\Override]
    public function getLocale(Request $request): ?string
    {
        return null;
    }
}
