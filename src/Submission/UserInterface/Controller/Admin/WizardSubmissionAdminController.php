<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Admin;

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
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAccessInterface;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Shared\Application\Check\HandlesSynchronously;
use Yiggle\FormWizardBundle\Submission\Application\Admin\Inbox\InboxFilters;
use Yiggle\FormWizardBundle\Submission\Application\Admin\Message\ModifySubmissionMessage;
use Yiggle\FormWizardBundle\Submission\Application\Admin\Message\RemoveSubmissionMessage;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminQueryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionDetailBuilder;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionListColumns;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionListFilter;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionNotFound;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * Lists, shows, updates and deletes the submissions of a form; other contexts add list columns and detail
 * fields through tagged hooks. Writes go as messages over `sulu_message_bus` (ADR 003).
 *
 * @internal
 */
final class WizardSubmissionAdminController extends AbstractController implements SecuredControllerInterface
{
    use HandlesSynchronously;

    private const int DEFAULT_LIMIT = 20;

    private const int MAX_LIMIT = 100;

    public function __construct(
        private readonly WizardFormRepositoryInterface $forms,
        private readonly WizardSubmissionRepositoryInterface $submissions,
        private readonly SubmissionAdminQueryInterface $queries,
        private readonly SubmissionListColumns $columns,
        private readonly TranslatorInterface $translator,
        private readonly SubmissionDetailBuilder $details,
        private readonly FormAccessInterface $formAccess,
        private readonly InboxFilters $inboxFilters,
        #[Autowire(service: 'sulu_message_bus')]
        MessageBusInterface $messageBus,
    ) {
        $this->messageBus = $messageBus;
    }

    #[Route('/admin/api/fw/forms/{id}/submissions', name: 'fw_submissions_list', methods: ['GET'])]
    public function list(string $id, Request $request): JsonResponse
    {
        $this->formAccess->isGranted($id, SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW) || throw new AccessDeniedHttpException();
        $form = $this->forms->findByUuid($id) ?? throw new NotFoundHttpException();
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(self::MAX_LIMIT, max(1, $request->query->getInt('limit', self::DEFAULT_LIMIT)));
        $search = trim($request->query->getString('search'));
        $search = $search !== '' ? $search : null;
        // The inbox sends a chip; Sulu-style `filter[...]` stays for other callers of this endpoint.
        $chip = $request->query->getString('chip');
        $filter = $chip !== ''
            ? $this->inboxFilters->filterFor($chip, $form->getUuid())
            : SubmissionListFilter::fromQuery($request->query->all('filter'));
        $result = $this->queries->findPageForForm($form->getUuid(), $page, $limit, $search, $filter);
        $locale = $request->getLocale();
        $columns = $this->columns->for($result['items'], $locale);

        return new JsonResponse([
            '_embedded' => [
                SubmissionAdminKeys::RESOURCE_KEY => array_map(
                    fn (WizardSubmissionInterface $submission): array => [...$this->row($submission, $locale), ...$columns[$submission->getUuid()] ?? []],
                    $result['items'],
                ),
            ],
            'total' => $result['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / $limit)),
            'limit' => $limit,
            'counts' => $this->inboxFilters->counts($form->getUuid(), $search, $locale),
            'form' => [
                'published' => $form->isPublished(),
            ],
        ]);
    }

    #[Route('/admin/api/fw/submissions/{uuid}', name: 'fw_submissions_detail', methods: ['GET'])]
    public function detail(string $uuid, Request $request): JsonResponse
    {
        $submission = $this->grantedSubmission($uuid, PermissionTypes::VIEW);

        $locale = $request->getLocale();

        // The row lets the inbox update the person in its list in place after an action.
        return new JsonResponse([
            ...$this->details->build($submission, $locale),
            'row' => [...$this->row($submission, $locale), ...$this->columns->for([$submission], $locale)[$submission->getUuid()] ?? []],
        ]);
    }

    #[Route('/admin/api/fw/submissions/{uuid}', name: 'fw_submissions_update', methods: ['PUT'])]
    public function update(string $uuid, Request $request): JsonResponse
    {
        $this->grantedSubmission($uuid, PermissionTypes::EDIT);
        $payload = $request->toArray();
        $note = $payload['internalNote'] ?? null;
        $this->dispatch(new ModifySubmissionMessage($uuid, ($payload['handled'] ?? false) === true, \is_string($note) ? $note : null));

        return $this->detail($uuid, $request);
    }

    #[Route('/admin/api/fw/submissions/{uuid}', name: 'fw_submissions_delete', methods: ['DELETE'])]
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

    private function grantedSubmission(string $uuid, string $permission): WizardSubmissionInterface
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
    private function row(WizardSubmissionInterface $submission, string $locale): array
    {
        $cents = $submission->getTotalAmountCents();

        return [
            'id' => $submission->getUuid(),
            'createdAt' => $submission->getCreatedAt()->format(\DATE_ATOM),
            'total' => $cents !== null && $cents > 0 ? \sprintf('%s %s', $submission->getCurrency() === 'EUR' ? '€' : $submission->getCurrency(), number_format($cents / 100, 2, ',', '.')) : null,
            'status' => $this->translator->trans('yiggle_form_wizard.submission.status.' . $submission->getStatus()->value, [], 'yiggle_form_wizard', $locale),
            'handled' => $submission->getHandledAt() !== null,
            'amount' => $cents,
            'currency' => $submission->getCurrency(),
            'submissionStatus' => $submission->getStatus()->value,
        ];
    }
}
