<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\UserInterface\Mail\Controller\Admin;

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
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Form\Application\Admin\FormAdminPermissions;
use Yiggle\Hive\Form\Application\Locale\FormLocale;
use Yiggle\Hive\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\AdminMailRecipientInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\SubmissionMailerInterface;
use Yiggle\Hive\Submission\Application\Sample\SampleSubmissionFactory;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Sends both mails of a form, filled with example answers, to the admin who asks for it.
 *
 * @internal
 */
#[Route('/admin/api/hive/forms/{id}/test-mail', name: 'hive_admin_test_mail', methods: ['POST'])]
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
                'message' => $this->translator->trans('yiggle_hive.mail.test_mail.no_address', [], 'admin'),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $sample = $this->locale->run($form, fn (): WizardSubmissionInterface => $this->samples->create($form, $to, $request->getSchemeAndHttpHost()));
        $sent = $this->mailer->sendTestMails($sample, $to);
        if ($sent === 0) {
            return $this->json([
                'message' => $this->translator->trans('yiggle_hive.mail.test_mail.no_sender', [], 'admin'),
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
