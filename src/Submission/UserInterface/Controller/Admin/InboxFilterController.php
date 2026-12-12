<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Controller\Admin;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Submission\Application\Admin\Inbox\InboxAnswerFilters;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;

/**
 * The choice questions of a form the inbox filter panel offers, with their options as the editor reads them.
 *
 * @internal
 */
final class InboxFilterController extends AbstractController implements SecuredControllerInterface
{
    public function __construct(
        private readonly FormRepositoryInterface $forms,
        private readonly FormAccessInterface $formAccess,
        private readonly InboxAnswerFilters $answerFilters,
    ) {
    }

    #[Route('/admin/api/hive/forms/{id}/inbox-filters', name: 'hive_inbox_filters', methods: ['GET'])]
    public function questions(string $id, Request $request): JsonResponse
    {
        $this->formAccess->isGranted($id, SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW) || throw new AccessDeniedHttpException();
        $form = $this->forms->findByUuid($id) ?? throw new NotFoundHttpException();

        return new JsonResponse([
            'questions' => $this->answerFilters->questions($form, $request->getLocale()),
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
}
