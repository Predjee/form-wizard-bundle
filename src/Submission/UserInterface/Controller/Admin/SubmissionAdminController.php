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
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Form\Application\Admin\FormReferencesInterface;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Shared\Application\Check\HandlesSynchronously;
use Yiggle\Hive\Shared\Application\Money\MoneyFormatter;
use Yiggle\Hive\Submission\Application\Admin\Inbox\InboxFilters;
use Yiggle\Hive\Submission\Application\Admin\Message\ModifySubmissionMessage;
use Yiggle\Hive\Submission\Application\Admin\Message\RemoveSubmissionMessage;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminQueryInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionDetailBuilder;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListColumns;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListFilter;
use Yiggle\Hive\Submission\Application\Admin\SubmissionNotFound;
use Yiggle\Hive\Submission\Domain\Model\FollowUpIsOff;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

/**
 * Lists, shows, updates and deletes the submissions of a form; other contexts add list columns and detail
 * fields through tagged hooks. Writes go as messages over `sulu_message_bus`.
 *
 * @internal
 */
final class SubmissionAdminController extends AbstractController implements SecuredControllerInterface
{
    use HandlesSynchronously;

    private const int DEFAULT_LIMIT = 20;

    private const int MAX_LIMIT = 100;

    public function __construct(
        private readonly FormRepositoryInterface $forms,
        private readonly SubmissionRepositoryInterface $submissions,
        private readonly SubmissionAdminQueryInterface $queries,
        private readonly SubmissionListColumns $columns,
        private readonly TranslatorInterface $translator,
        private readonly SubmissionDetailBuilder $details,
        private readonly FormAccessInterface $formAccess,
        private readonly InboxFilters $inboxFilters,
        private readonly FormReferencesInterface $references,
        private readonly MoneyFormatter $money,
        #[Autowire(service: 'sulu_message_bus')]
        MessageBusInterface $messageBus,
    ) {
        $this->messageBus = $messageBus;
    }

    #[Route('/admin/api/hive/forms/{id}/submissions', name: 'hive_submissions_list', methods: ['GET'])]
    public function list(string $id, Request $request): JsonResponse
    {
        $this->formAccess->isGranted($id, SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW) || throw new AccessDeniedHttpException();
        $form = $this->forms->findByUuid($id) ?? throw new NotFoundHttpException();
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(self::MAX_LIMIT, max(1, $request->query->getInt('limit', self::DEFAULT_LIMIT)));
        $search = trim($request->query->getString('search'));
        $search = $search !== '' ? $search : null;
        // The inbox sends a chip; other API callers filter by status, period and handled with `filter[...]`.
        $chip = $request->query->getString('chip');
        try {
            $filter = $chip !== ''
                ? $this->inboxFilters->filterFor($chip, $form)
                : SubmissionListFilter::fromQuery($request->query->all('filter'), $form);
        } catch (FollowUpIsOff $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }
        $result = $this->queries->findPageForForm($form->getUuid(), $page, $limit, $search, $filter);
        $locale = $request->getLocale();
        $columns = $this->columns->for($result['items'], $locale);

        return new JsonResponse([
            '_embedded' => [
                SubmissionAdminKeys::RESOURCE_KEY => array_map(
                    fn (SubmissionInterface $submission): array => [...$this->row($submission, $locale), ...$columns[$submission->getUuid()] ?? []],
                    $result['items'],
                ),
            ],
            'total' => $result['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / $limit)),
            'limit' => $limit,
            'counts' => $this->inboxFilters->counts($form, $search, $locale),
            'form' => [
                'published' => $form->isPublished(),
                'followUp' => $form->followsUpSubmissions(),
                // Only the empty inbox names the pages the form is on, as its next step.
                'pages' => $result['total'] === 0 ? array_column($this->references->referencingResources($form->getUuid()), 'title') : [],
            ],
        ]);
    }

    #[Route('/admin/api/hive/submissions/{uuid}', name: 'hive_submissions_detail', methods: ['GET'])]
    public function detail(string $uuid, Request $request): JsonResponse
    {
        $submission = $this->grantedSubmission($uuid, PermissionTypes::VIEW);

        $locale = $request->getLocale();

        // The row lets the inbox update the person in its list in place after an action.
        return new JsonResponse([
            ...$this->details->build($submission, $locale),
            'cancellable' => $submission->getStatus()->canBeCancelled(),
            'followUp' => $submission->getForm()->followsUpSubmissions(),
            'row' => [...$this->row($submission, $locale), ...$this->columns->for([$submission], $locale)[$submission->getUuid()] ?? []],
        ]);
    }

    #[Route('/admin/api/hive/submissions/{uuid}', name: 'hive_submissions_update', methods: ['PUT'])]
    public function update(string $uuid, Request $request): JsonResponse
    {
        $this->grantedSubmission($uuid, PermissionTypes::EDIT);
        $payload = $request->toArray();
        $note = $payload['internalNote'] ?? null;
        $handled = $payload['handled'] ?? null;
        \is_bool($handled) || $handled === null || throw new BadRequestHttpException('The handled flag is true or false.');
        try {
            $this->dispatch(new ModifySubmissionMessage($uuid, $handled, \is_string($note) ? $note : null));
        } catch (FollowUpIsOff $exception) {
            throw new UnprocessableEntityHttpException($exception->getMessage(), $exception);
        }

        return $this->detail($uuid, $request);
    }

    #[Route('/admin/api/hive/submissions/{uuid}', name: 'hive_submissions_delete', methods: ['DELETE'])]
    public function delete(string $uuid): JsonResponse
    {
        $this->grantedSubmission($uuid, PermissionTypes::DELETE);
        $this->dispatch(new RemoveSubmissionMessage($uuid));

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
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

    private function grantedSubmission(string $uuid, string $permission): SubmissionInterface
    {
        $submission = $this->submissions->findByUuid($uuid) ?? throw new NotFoundHttpException();
        $this->formAccess->isGranted($submission->getForm()->getUuid(), SubmissionAdminKeys::SECURITY_CONTEXT, $permission) || throw new AccessDeniedHttpException();

        return $submission;
    }

    private function dispatch(ModifySubmissionMessage|RemoveSubmissionMessage $message): void
    {
        try {
            $this->handleSynchronously(new Envelope($message, [new EnableFlushStamp()]));
        } catch (SubmissionNotFound) {
            throw new NotFoundHttpException();
        }
    }

    /**
     * @return array<string, string|int|bool|null>
     */
    private function row(SubmissionInterface $submission, string $locale): array
    {
        $cents = $submission->getTotalAmountMinor();

        return [
            'id' => $submission->getUuid(),
            'reference' => $submission->getReference(),
            'createdAt' => $submission->getCreatedAt()->format(\DATE_ATOM),
            'total' => $cents !== null && $cents > 0 ? $this->money->format($cents, $submission->getCurrency(), $locale) : null,
            'status' => $this->translator->trans('yiggle_hive.submission.status.' . $submission->getStatus()->value, [], 'yiggle_hive', $locale),
            'handled' => $submission->getHandledAt() !== null,
            'amount' => $cents,
            'currency' => $submission->getCurrency(),
            'submissionStatus' => $submission->getStatus()->value,
        ];
    }
}
