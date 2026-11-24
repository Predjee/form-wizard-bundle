<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Admin;

use Psr\Clock\ClockInterface;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Mail\Application\Confirmation\ConfirmationResender;
use Yiggle\FormWizardBundle\Mail\Application\MessageHandler\SendConfirmationMailsHandler;
use Yiggle\FormWizardBundle\Mail\Application\Port\CustomerMailerInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminQueryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionDetailBuilder;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionListFilter;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Upload\Application\Storage\WizardFileStorageInterface;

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
        private readonly WizardFormRepositoryInterface $forms,
        private readonly WizardSubmissionRepositoryInterface $submissions,
        private readonly SubmissionAdminQueryInterface $queries,
        private readonly CustomerMailerInterface $customerMailer,
        private readonly ConfirmationResender $resender,
        private readonly TranslatorInterface $translator,
        private readonly SubmissionDetailBuilder $details,
        private readonly WizardFileStorageInterface $files,
        private readonly ClockInterface $clock = new NativeClock(),
    ) {
    }

    #[Route('/admin/api/fw/forms/{id}/submissions', name: 'fw_submissions_list', methods: ['GET'])]
    public function list(string $id, Request $request): JsonResponse
    {
        $form = $this->forms->findByUuid($id) ?? throw new NotFoundHttpException();
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(self::MAX_LIMIT, max(1, $request->query->getInt('limit', self::DEFAULT_LIMIT)));
        $search = trim($request->query->getString('search'));

        $filter = SubmissionListFilter::fromQuery($request->query->all('filter'));
        $result = $this->queries->findPageForForm($form->getUuid(), $page, $limit, $search !== '' ? $search : null, $filter);
        $uuids = array_map(static fn (WizardSubmissionInterface $submission): string => $submission->getUuid(), $result['items']);
        $sentAt = $this->queries->sentAt($uuids, SendConfirmationMailsHandler::TYPE);
        $locale = $request->getLocale();

        return new JsonResponse([
            '_embedded' => [
                SubmissionAdminKeys::RESOURCE_KEY => array_map(
                    fn (WizardSubmissionInterface $submission): array => $this->row($submission, $sentAt[$submission->getUuid()] ?? null, $locale),
                    $result['items'],
                ),
            ],
            'total' => $result['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / $limit)),
            'limit' => $limit,
        ]);
    }

    #[Route('/admin/api/fw/submissions/{uuid}', name: 'fw_submissions_detail', methods: ['GET'])]
    public function detail(string $uuid, Request $request): JsonResponse
    {
        $submission = $this->submissions->findByUuid($uuid) ?? throw new NotFoundHttpException();

        return new JsonResponse($this->details->build($submission, $this->queries->notificationsFor($uuid), $request->getLocale()));
    }

    #[Route('/admin/api/fw/submissions/{uuid}', name: 'fw_submissions_update', methods: ['PUT'])]
    public function update(string $uuid, Request $request): JsonResponse
    {
        $submission = $this->submissions->findByUuid($uuid) ?? throw new NotFoundHttpException();
        $payload = $request->toArray();

        $handled = ($payload['handled'] ?? false) === true;
        if ($handled !== ($submission->getHandledAt() !== null)) {
            $submission->setHandledAt($handled ? $this->clock->now() : null);
        }
        $note = \is_string($payload['internalNote'] ?? null) ? trim($payload['internalNote']) : '';
        $submission->setInternalNote($note === '' ? null : mb_substr($note, 0, 10_000));
        $this->submissions->save($submission);

        return $this->detail($uuid, $request);
    }

    #[Route('/admin/api/fw/submissions/{uuid}', name: 'fw_submissions_delete', methods: ['DELETE'])]
    public function delete(string $uuid): JsonResponse
    {
        $submission = $this->submissions->findByUuid($uuid) ?? throw new NotFoundHttpException();
        $this->files->deleteSubmissionFiles($submission->getUuid());
        $this->submissions->remove($submission);

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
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
        return SubmissionAdminKeys::SECURITY_CONTEXT;
    }

    #[\Override]
    public function getLocale(Request $request): ?string
    {
        return null;
    }

    /**
     * @return array<string, string|bool|null>
     */
    private function row(WizardSubmissionInterface $submission, ?\DateTimeImmutable $confirmedAt, string $locale): array
    {
        $cents = $submission->getTotalAmountCents();

        return [
            'id' => $submission->getUuid(),
            'createdAt' => $submission->getCreatedAt()->format(\DATE_ATOM),
            'email' => $this->customerMailer->customerAddress($submission),
            'total' => $cents !== null && $cents > 0 ? \sprintf('%s %s', $submission->getCurrency() === 'EUR' ? '€' : $submission->getCurrency(), number_format($cents / 100, 2, ',', '.')) : null,
            'status' => $this->translator->trans('yiggle_form_wizard.submission_status.' . $submission->getStatus()->value, [], 'yiggle_form_wizard', $locale),
            'confirmation' => $this->confirmation($submission, $confirmedAt, $locale),
            'handled' => $submission->getHandledAt() !== null,
        ];
    }

    private function confirmation(WizardSubmissionInterface $submission, ?\DateTimeImmutable $confirmedAt, string $locale): string
    {
        if ($confirmedAt !== null) {
            return $this->translator->trans('yiggle_form_wizard.submissions.confirmation.sent', [
                '%date%' => $confirmedAt->format('d-m-Y H:i'),
            ], self::DOMAIN, $locale);
        }

        return $this->trans($submission->getStatus() === SubmissionStatus::Completed
            ? 'yiggle_form_wizard.submissions.confirmation.unsent'
            : 'yiggle_form_wizard.submissions.confirmation.not_applicable', $locale);
    }

    private function trans(string $key, string $locale): string
    {
        return $this->translator->trans($key, [], self::DOMAIN, $locale);
    }
}
