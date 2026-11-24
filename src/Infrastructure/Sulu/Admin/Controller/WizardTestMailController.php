<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Controller;

use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Application\Contract\AdminMailRecipientInterface;
use Yiggle\FormWizardBundle\Application\Mail\SampleSubmissionFactory;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Infrastructure\Notification\EmailNotifier;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardKeys;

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
        private readonly EmailNotifier $notifier,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Request $request, string $id): JsonResponse
    {
        $form = $this->forms->findByUuid($id) ?? throw new NotFoundHttpException();
        $to = $this->recipient->current();
        if ($to === null) {
            return $this->json([
                'message' => $this->translator->trans('yiggle_form_wizard.admin.test_mail.no_address', [], 'admin'),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $sent = $this->notifier->sendTestMails($this->samples->create($form, $to, $request->getSchemeAndHttpHost()), $to);
        if ($sent === 0) {
            return $this->json([
                'message' => $this->translator->trans('yiggle_form_wizard.admin.test_mail.no_sender', [], 'admin'),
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
        return FormWizardKeys::SECURITY_CONTEXT;
    }

    #[\Override]
    public function getLocale(Request $request): ?string
    {
        return null;
    }
}
