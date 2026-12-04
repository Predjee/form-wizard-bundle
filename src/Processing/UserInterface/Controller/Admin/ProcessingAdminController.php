<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\UserInterface\Controller\Admin;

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
use Yiggle\FormWizardBundle\Mail\Application\Confirmation\ConfirmationDelivery;
use Yiggle\FormWizardBundle\Mail\Application\Message\SendStatusMail;
use Yiggle\FormWizardBundle\Processing\Application\Admin\ProcessingActivityLogInterface;
use Yiggle\FormWizardBundle\Processing\Application\Admin\ProcessingAdminKeys;
use Yiggle\FormWizardBundle\Processing\Application\Monitoring\ProcessingOverviewBuilder;
use Yiggle\FormWizardBundle\Processing\Application\Query\ProcessingQueryInterface;
use Yiggle\FormWizardBundle\Processing\Application\Queue\FailedMessage;
use Yiggle\FormWizardBundle\Processing\Application\Queue\MessageQueueInterface;
use Yiggle\FormWizardBundle\Submission\Application\Message\ProcessSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * Technical view on the background processing: queue, consumer, failed messages and confirmations that never went out.
 * Retrying (POST) needs EDIT and removing (DELETE) needs DELETE on the processing context. Shows no answers or addresses.
 *
 * @internal
 */
#[Route('/admin/api/fw/processing')]
final class ProcessingAdminController extends AbstractController implements SecuredControllerInterface
{
    private const int LIST_LIMIT = 100;

    private const string DOMAIN = 'admin';

    public function __construct(
        private readonly ProcessingOverviewBuilder $overview,
        private readonly MessageQueueInterface $queue,
        private readonly ProcessingQueryInterface $processing,
        private readonly WizardSubmissionRepositoryInterface $submissions,
        private readonly TranslatorInterface $translator,
        private readonly ProcessingActivityLogInterface $activity,
        private readonly ClockInterface $clock = new NativeClock(),
    ) {
    }

    #[Route('', name: 'fw_processing_overview', methods: ['GET'])]
    public function overview(): JsonResponse
    {
        return new JsonResponse($this->overview->build($this->clock->now()));
    }

    #[Route('/failed-messages', name: 'fw_processing_failed_messages', methods: ['GET'])]
    public function failedMessages(Request $request): JsonResponse
    {
        $messages = $this->queue->failedMessages(self::LIST_LIMIT) ?? [];
        $forms = $this->formTitles(array_values(array_filter(array_map(
            static fn (FailedMessage $message): ?string => $message->submissionUuid,
            $messages,
        ))));
        $locale = $request->getLocale();

        return $this->collection(ProcessingAdminKeys::RESOURCE_KEY_FAILED_MESSAGES, array_map(
            fn (FailedMessage $message): array => [
                'id' => $message->id,
                'failedAt' => $message->failedAt?->format(\DATE_ATOM),
                'message' => $this->messageLabel($message, $locale),
                'form' => $message->submissionUuid !== null ? ($forms[$message->submissionUuid] ?? $this->trans('yiggle_form_wizard.processing.submission_gone', $locale)) : null,
                'reference' => $message->submissionUuid,
                'error' => $message->error,
                'errorClass' => $message->errorClass,
                'retries' => $message->retries,
            ],
            $messages,
        ));
    }

    #[Route('/failed-messages/{id}', name: 'fw_processing_failed_message', methods: ['DELETE'])]
    public function removeFailedMessage(string $id): Response
    {
        if (! $this->queue->remove($id)) {
            throw new NotFoundHttpException();
        }

        $this->activity->failedMessageRemoved($id);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/failed-messages/{id}/retry', name: 'fw_processing_failed_message_retry', methods: ['POST'])]
    public function retryFailedMessage(string $id, Request $request): JsonResponse
    {
        if (! $this->queue->retry($id)) {
            throw new NotFoundHttpException();
        }

        return new JsonResponse([
            'message' => $this->trans('yiggle_form_wizard.processing.retry.queued', $request->getLocale()),
        ]);
    }

    #[Route('/unconfirmed', name: 'fw_processing_unconfirmed', methods: ['GET'])]
    public function unconfirmed(Request $request): JsonResponse
    {
        $before = ProcessingOverviewBuilder::unconfirmedBefore($this->clock->now());
        $items = $this->processing->findUnconfirmed(ConfirmationDelivery::TYPES, $before, self::LIST_LIMIT);
        $locale = $request->getLocale();

        return $this->collection(
            ProcessingAdminKeys::RESOURCE_KEY_UNCONFIRMED,
            array_map(fn (WizardSubmissionInterface $submission): array => [
                'id' => $submission->getUuid(),
                'createdAt' => $submission->getCreatedAt()->format(\DATE_ATOM),
                'form' => $submission->getForm()->getTitle(),
                'status' => $this->translator->trans('yiggle_form_wizard.submission.status.' . $submission->getStatus()->value, [], 'yiggle_form_wizard', $locale),
            ], $items),
            $this->processing->countUnconfirmed(ConfirmationDelivery::TYPES, $before),
        );
    }

    #[\Override]
    public function getSecurityContext(): string
    {
        return ProcessingAdminKeys::SECURITY_CONTEXT;
    }

    #[\Override]
    public function getLocale(Request $request): ?string
    {
        return null;
    }

    private function messageLabel(FailedMessage $message, string $locale): string
    {
        return match ($message->messageClass) {
            ProcessSubmission::class => $this->trans('yiggle_form_wizard.processing.message.confirmation', $locale),
            SendStatusMail::class => $this->trans('yiggle_form_wizard.processing.message.' . ($message->mailType ?? 'status_mail'), $locale),
            default => $message->messageClass,
        };
    }

    /**
     * @param list<string> $uuids
     * @return array<string, string> form title per submission uuid
     */
    private function formTitles(array $uuids): array
    {
        $titles = [];
        foreach (array_unique($uuids) as $uuid) {
            $submission = $this->submissions->findByUuid($uuid);
            if ($submission !== null) {
                $titles[$uuid] = $submission->getForm()->getTitle();
            }
        }

        return $titles;
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function collection(string $resourceKey, array $items, ?int $total = null): JsonResponse
    {
        return new JsonResponse([
            '_embedded' => [
                $resourceKey => $items,
            ],
            'total' => $total ?? \count($items),
        ]);
    }

    private function trans(string $key, string $locale): string
    {
        return $this->translator->trans($key, [], self::DOMAIN, $locale);
    }
}
