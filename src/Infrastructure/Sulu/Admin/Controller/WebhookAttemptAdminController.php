<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Controller;

use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Domain\Entity\WebhookAttempt;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository\WebhookAttemptRepository;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardKeys;

/**
 * @internal The most recent webhook deliveries of a form; no answers or personal data.
 */
final class WebhookAttemptAdminController extends AbstractController implements SecuredControllerInterface
{
    public function __construct(
        private readonly WizardFormRepositoryInterface $forms,
        private readonly WebhookAttemptRepository $attempts,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/admin/api/fw/forms/{id}/webhook-attempts', name: 'fw_webhook_attempts_list', methods: ['GET'])]
    public function list(string $id, Request $request): JsonResponse
    {
        $form = $this->forms->findByUuid($id) ?? throw new NotFoundHttpException();
        $locale = $request->getLocale();
        $rows = array_map(fn (WebhookAttempt $attempt): array => [
            'id' => (string) $attempt->getId(),
            'attemptedAt' => $attempt->getAttemptedAt()->format(\DATE_ATOM),
            'event' => $this->translator->trans('yiggle_form_wizard.admin.webhooks.event_' . ($attempt->getEvent() === 'submission.created' ? 'created' : 'completed'), [], 'admin', $locale),
            'url' => $attempt->getUrl(),
            'result' => $attempt->isSuccessful()
                ? $this->translator->trans('yiggle_form_wizard.webhook_attempts.ok', [
                    '{status}' => $attempt->getStatusCode(),
                ], 'admin', $locale)
                : $this->translator->trans('yiggle_form_wizard.webhook_attempts.failed', [
                    '{error}' => $attempt->getError() ?? (string) $attempt->getStatusCode(),
                ], 'admin', $locale),
            'reference' => $attempt->getSubmissionUuid(),
            'duration' => $attempt->getDurationMs() . ' ms',
        ], $this->attempts->latestForForm($form->getUuid()));

        return new JsonResponse([
            '_embedded' => [
                FormWizardKeys::RESOURCE_KEY_WEBHOOK_ATTEMPTS => $rows,
            ],
            'total' => \count($rows),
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
