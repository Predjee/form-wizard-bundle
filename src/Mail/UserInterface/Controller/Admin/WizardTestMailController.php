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
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Form\Application\Locale\FormLocale;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\AdminMailRecipientInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\SubmissionMailerInterface;
use Yiggle\FormWizardBundle\Submission\Application\Sample\SampleSubmissionFactory;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Sends both mails of a form, filled with example answers, to the admin who asks for it.
 *
 * @internal
 */
#[Route('/admin/api/fw/forms/{id}/test-mail', name: 'fw_admin_test_mail', methods: ['POST'])]
final class WizardTestMailController extends AbstractController implements SecuredControllerInterface
{
    public function __construct(
        private readonly WizardFormRepositoryInterface $forms,
        private readonly AdminMailRecipientInterface $recipient,
        private readonly SampleSubmissionFactory $samples,
        private readonly SubmissionMailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        private readonly FormLocale $locale,
        private readonly FormAccessInterface $formAccess,
    ) {
    }

    public function __invoke(Request $request, string $id): JsonResponse
    {
        $this->formAccess->isGranted($id, FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::ADD) || throw new AccessDeniedHttpException();
        $form = $this->forms->findByUuid($id) ?? throw new NotFoundHttpException();
        $to = $this->recipient->current();
        if ($to === null) {
            return $this->json([
                'message' => $this->translator->trans('yiggle_form_wizard.mail.test_mail.no_address', [], 'admin'),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $sample = $this->locale->run($form, fn (): WizardSubmissionInterface => $this->samples->create($form, $to, $request->getSchemeAndHttpHost()));
        $sent = $this->mailer->sendTestMails($sample, $to);
        if ($sent === 0) {
            return $this->json([
                'message' => $this->translator->trans('yiggle_form_wizard.mail.test_mail.no_sender', [], 'admin'),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json([
            'to' => $to,
            'sent' => $sent,
        ]);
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
