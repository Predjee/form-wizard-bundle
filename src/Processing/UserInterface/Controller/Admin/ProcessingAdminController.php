<?php

declare(strict_types=1);

namespace Yiggle\Hive\Processing\UserInterface\Controller\Admin;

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
use Yiggle\Hive\Notification\Application\Mail\Confirmation\ConfirmationDelivery;
use Yiggle\Hive\Notification\Application\Mail\Message\SendStatusMail;
use Yiggle\Hive\Processing\Application\Admin\ProcessingActivityLogInterface;
use Yiggle\Hive\Processing\Application\Admin\ProcessingAdminKeys;
use Yiggle\Hive\Processing\Application\Monitoring\ProcessingOverviewBuilder;
use Yiggle\Hive\Processing\Application\Query\ProcessingQueryInterface;
use Yiggle\Hive\Processing\Application\Queue\FailedMessage;
use Yiggle\Hive\Processing\Application\Queue\MessageQueueInterface;
use Yiggle\Hive\Submission\Application\Message\ProcessSubmission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

/**
 * Technical view on the background processing: queue, consumer, failed messages and confirmations that never went out.
 * Retrying (POST) needs EDIT and removing (DELETE) needs DELETE on the processing context. Shows no answers or addresses.
 *
 * @internal
 */
#[Route('/admin/api/hive/processing')]
final class ProcessingAdminController extends AbstractController implements SecuredControllerInterface
{
    private const int LIST_LIMIT = 100;

    private const string DOMAIN = 'admin';

    public function __construct(
        private readonly ProcessingOverviewBuilder $overview,
        private readonly MessageQueueInterface $queue,
        private readonly ProcessingQueryInterface $processing,
        private readonly SubmissionRepositoryInterface $submissions,
        private readonly TranslatorInterface $translator,
        private readonly ProcessingActivityLogInterface $activity,
        private readonly ClockInterface $clock = new NativeClock(),
    ) {
    }

    #[Route('', name: 'hive_processing_overview', methods: ['GET'])]
    public function overview(): JsonResponse
    {
        return new JsonResponse($this->overview->build($this->clock->now()));
    }

    #[Route('/failed-messages', name: 'hive_processing_failed_messages', methods: ['GET'])]
    public function failedMessages(Request $request): JsonResponse
    {
        $messages = $this->queue->failedMessages(self::LIST_LIMIT) ?? [];
        $submissions = $this->submissionsByUuid(array_values(array_filter(array_map(
            static fn (FailedMessage $message): ?string => $message->submissionUuid,
            $messages,
        ))));
        $locale = $request->getLocale();

        return $this->collection(ProcessingAdminKeys::RESOURCE_KEY_FAILED_MESSAGES, array_map(
            fn (FailedMessage $message): array => [
                'id' => $message->id,
                'failedAt' => $message->failedAt?->format(\DATE_ATOM),
                'message' => $this->messageLabel($message, $locale),
                'form' => $message->submissionUuid !== null
                    ? ($submissions[$message->submissionUuid]?->getForm()->getTitle() ?? $this->trans('yiggle_hive.processing.submission_gone', $locale))
                    : null,
                'reference' => $message->submissionUuid !== null ? $submissions[$message->submissionUuid]?->getReference() : null,
                'error' => $message->error,
                'errorClass' => $message->errorClass,
                'retries' => $message->retries,
            ],
            $messages,
        ));
    }

    #[Route('/failed-messages/{id}', name: 'hive_processing_failed_message', methods: ['DELETE'])]
    public function removeFailedMessage(string $id): Response
    {
        if (! $this->queue->remove($id)) {
            throw new NotFoundHttpException();
        }

        $this->activity->failedMessageRemoved($id);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/failed-messages/{id}/retry', name: 'hive_processing_failed_message_retry', methods: ['POST'])]
    public function retryFailedMessage(string $id, Request $request): JsonResponse
    {
        if (! $this->queue->retry($id)) {
            throw new NotFoundHttpException();
        }

        return new JsonResponse([
            'message' => $this->trans('yiggle_hive.processing.retry.queued', $request->getLocale()),
        ]);
    }

    #[Route('/unconfirmed', name: 'hive_processing_unconfirmed', methods: ['GET'])]
    public function unconfirmed(Request $request): JsonResponse
    {
        $before = ProcessingOverviewBuilder::unconfirmedBefore($this->clock->now());
        $items = $this->processing->findUnconfirmed(ConfirmationDelivery::TYPES, $before, self::LIST_LIMIT);
        $locale = $request->getLocale();

        return $this->collection(
            ProcessingAdminKeys::RESOURCE_KEY_UNCONFIRMED,
            array_map(fn (SubmissionInterface $submission): array => [
                'id' => $submission->getUuid(),
                'reference' => $submission->getReference(),
                'createdAt' => $submission->getCreatedAt()->format(\DATE_ATOM),
                'form' => $submission->getForm()->getTitle(),
                'status' => $this->translator->trans('yiggle_hive.submission.status.' . $submission->getStatus()->value, [], 'yiggle_hive', $locale),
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
            ProcessSubmission::class => $this->trans('yiggle_hive.processing.message.confirmation', $locale),
            SendStatusMail::class => $this->trans('yiggle_hive.processing.message.' . ($message->mailType ?? 'status_mail'), $locale),
            default => $message->messageClass,
        };
    }

    /**
     * @param list<string> $uuids
     *
     * @return array<string, SubmissionInterface|null> by uuid, null for a submission that no longer exists
     */
    private function submissionsByUuid(array $uuids): array
    {
        $submissions = [];
        foreach (array_unique($uuids) as $uuid) {
            $submissions[$uuid] = $this->submissions->findByUuid($uuid);
        }

        return $submissions;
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
