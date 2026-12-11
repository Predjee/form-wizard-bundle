<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Controller\Admin;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\SecuredControllerInterface;
use Sulu\Messenger\Infrastructure\Symfony\Messenger\FlushMiddleware\EnableFlushStamp;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Form\Domain\Mail\RegistrationMailType;
use Yiggle\Hive\Shared\Application\Check\HandlesSynchronously;
use Yiggle\Hive\Submission\Application\Admin\Message\CancelSubmissionMessage;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

/**
 * The cancel dialog of the inbox: what cancelling a registration changes, and the cancellation itself as a message
 * over `sulu_message_bus`. Both need edit on the submissions of the form. Money is never refunded here.
 *
 * @internal
 */
final class CancelSubmissionAdminController extends AbstractController implements SecuredControllerInterface
{
    use HandlesSynchronously;

    public function __construct(
        private readonly SubmissionRepositoryInterface $submissions,
        private readonly FormAccessInterface $formAccess,
        private readonly SubmissionReservations $reservations,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'sulu_message_bus')]
        MessageBusInterface $messageBus,
    ) {
        $this->messageBus = $messageBus;
    }

    #[Route('/admin/api/hive/submissions/{uuid}/cancel', name: 'hive_submissions_cancel_options', methods: ['GET'])]
    public function options(string $uuid, Request $request): JsonResponse
    {
        $submission = $this->granted($uuid);
        if (! $submission->getStatus()->canBeCancelled()) {
            return $this->alreadyCancelled($request);
        }
        $completed = $submission->getStatus() === SubmissionStatus::Completed;

        return new JsonResponse([
            // Only a completed registration has places to give away; an unfinished one always gives them back.
            'places' => $completed ? $this->reservations->heldPlaces($submission) : 0,
            'waiting' => ! $completed && $this->reservations->heldPlaces($submission) > 0,
            'paid' => $completed && ($submission->getTotalAmountMinor() ?? 0) > 0,
            'mail' => $submission->getForm()->getMailSettings()->getStatusMail(RegistrationMailType::RegistrationCancelled)->enabled,
        ]);
    }

    #[Route('/admin/api/hive/submissions/{uuid}/cancel', name: 'hive_submissions_cancel', methods: ['POST'])]
    public function cancel(string $uuid, Request $request): JsonResponse
    {
        if (! $this->granted($uuid)->getStatus()->canBeCancelled()) {
            return $this->alreadyCancelled($request);
        }
        $releasePlaces = $request->toArray()['releasePlaces'] ?? false;
        if (! \is_bool($releasePlaces)) {
            return new JsonResponse([
                'message' => 'releasePlaces must be true or false.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $this->handleSynchronously(new Envelope(new CancelSubmissionMessage($uuid, $releasePlaces), [new EnableFlushStamp()]));

        return new JsonResponse([
            'message' => $this->trans('done', $request),
        ]);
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

    private function granted(string $uuid): SubmissionInterface
    {
        $submission = $this->submissions->findByUuid($uuid) ?? throw new NotFoundHttpException();
        $this->formAccess->isGranted($submission->getForm()->getUuid(), SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT)
            || throw new AccessDeniedHttpException();

        return $submission;
    }

    private function alreadyCancelled(Request $request): JsonResponse
    {
        return new JsonResponse([
            'message' => $this->trans('already_cancelled', $request),
        ], Response::HTTP_CONFLICT);
    }

    private function trans(string $key, Request $request): string
    {
        return $this->translator->trans('yiggle_hive.submission.inbox.cancel.' . $key, [], 'admin', $request->getLocale());
    }
}
