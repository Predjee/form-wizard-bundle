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
use Yiggle\FormWizardBundle\Application\Contract\CustomerMailerInterface;
use Yiggle\FormWizardBundle\Application\MessageHandler\ProcessSubmissionHandler;
use Yiggle\FormWizardBundle\Application\Service\ConfirmationResender;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;
use Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository\WizardFormRepository;
use Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository\WizardSubmissionRepository;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardKeys;

/**
 * Lists the submissions of a form with their confirmation status (VIEW) and sends a confirmation again (EDIT).
 *
 * @internal
 */
final class WizardSubmissionAdminController extends AbstractController implements SecuredControllerInterface
{
    private const int DEFAULT_LIMIT = 20;

    private const int MAX_LIMIT = 100;

    private const string DOMAIN = 'admin';

    public function __construct(
        private readonly WizardFormRepository $forms,
        private readonly WizardSubmissionRepository $submissions,
        private readonly CustomerMailerInterface $customerMailer,
        private readonly ConfirmationResender $resender,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/admin/api/fw/forms/{id}/submissions', name: 'fw_submissions_list', methods: ['GET'])]
    public function list(string $id, Request $request): JsonResponse
    {
        $form = $this->forms->find($id) ?? throw new NotFoundHttpException();
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(self::MAX_LIMIT, max(1, $request->query->getInt('limit', self::DEFAULT_LIMIT)));
        $search = trim($request->query->getString('search'));

        $result = $this->submissions->findPageForForm($form->getUuid(), $page, $limit, $search !== '' ? $search : null);
        $uuids = array_map(static fn (WizardSubmission $submission): string => $submission->getUuid(), $result['items']);
        $sentAt = $this->submissions->sentAt($uuids, ProcessSubmissionHandler::TYPE);
        $locale = $request->getLocale();

        return new JsonResponse([
            '_embedded' => [
                FormWizardKeys::RESOURCE_KEY_SUBMISSIONS => array_map(
                    fn (WizardSubmission $submission): array => $this->row($submission, $sentAt[$submission->getUuid()] ?? null, $locale),
                    $result['items'],
                ),
            ],
            'total' => $result['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / $limit)),
            'limit' => $limit,
        ]);
    }

    #[Route('/admin/api/fw/submissions/{uuid}/resend-confirmation', name: 'fw_submissions_resend_confirmation', methods: ['POST'])]
    public function resendConfirmation(string $uuid, Request $request): JsonResponse
    {
        $submission = $this->submissions->findByUuid($uuid) ?? throw new NotFoundHttpException();
        $result = $this->resender->resend($submission);

        return new JsonResponse([
            'result' => $result->value,
            'message' => $this->trans('yiggle_form_wizard.submissions.resend.' . $result->value, $request->getLocale()),
        ], $result->isSent() ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    #[\Override]
    public function getSecurityContext(): string
    {
        return FormWizardKeys::SUBMISSIONS_SECURITY_CONTEXT;
    }

    #[\Override]
    public function getLocale(Request $request): ?string
    {
        return null;
    }

    /**
     * @return array<string, string|null>
     */
    private function row(WizardSubmission $submission, ?\DateTimeImmutable $confirmedAt, string $locale): array
    {
        $cents = $submission->getTotalAmountCents();

        return [
            'id' => $submission->getUuid(),
            'createdAt' => $submission->getCreatedAt()->format(\DATE_ATOM),
            'email' => $this->customerMailer->customerAddress($submission),
            'total' => $cents !== null && $cents > 0 ? \sprintf('%s %s', $submission->getCurrency() === 'EUR' ? '€' : $submission->getCurrency(), number_format($cents / 100, 2, ',', '.')) : null,
            'status' => $this->translator->trans('yiggle_form_wizard.email.status.' . $submission->getStatus()->value, [], 'yiggle_form_wizard', $locale),
            'confirmation' => $this->confirmation($submission, $confirmedAt, $locale),
        ];
    }

    private function confirmation(WizardSubmission $submission, ?\DateTimeImmutable $confirmedAt, string $locale): string
    {
        if ($confirmedAt !== null) {
            return $this->translator->trans('yiggle_form_wizard.submissions.confirmation.sent', [
                '%date%' => $confirmedAt->format('d-m-Y H:i'),
            ], self::DOMAIN, $locale);
        }

        return $this->trans($submission->getStatus() === PaymentStatus::Completed
            ? 'yiggle_form_wizard.submissions.confirmation.unsent'
            : 'yiggle_form_wizard.submissions.confirmation.not_applicable', $locale);
    }

    private function trans(string $key, string $locale): string
    {
        return $this->translator->trans($key, [], self::DOMAIN, $locale);
    }
}
