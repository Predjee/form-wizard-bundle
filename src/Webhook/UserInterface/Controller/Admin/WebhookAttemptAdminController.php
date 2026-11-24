<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\UserInterface\Controller\Admin;

use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Webhook\Application\Admin\WebhookAdminKeys;
use Yiggle\FormWizardBundle\Webhook\Domain\Model\WebhookAttempt;
use Yiggle\FormWizardBundle\Webhook\Domain\Repository\WebhookAttemptRepositoryInterface;

/**
 * @internal The most recent webhook deliveries of a form; no answers or personal data.
 */
final class WebhookAttemptAdminController extends AbstractController implements SecuredControllerInterface
{
    public function __construct(
        private readonly WizardFormRepositoryInterface $forms,
        private readonly WebhookAttemptRepositoryInterface $attempts,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/admin/api/fw/forms/{id}/webhook-attempts', name: WebhookAdminKeys::LIST_KEY_ATTEMPTS, methods: ['GET'])]
    public function list(string $id, Request $request): JsonResponse
    {
        $form = $this->forms->findByUuid($id) ?? throw new NotFoundHttpException();
        $locale = $request->getLocale();
        $rows = array_map(fn (WebhookAttempt $attempt): array => [
            'id' => (string) $attempt->getId(),
            'attemptedAt' => $attempt->getAttemptedAt()->format(\DATE_ATOM),
            'event' => $this->translator->trans('yiggle_form_wizard.webhook.settings.event_' . ($attempt->getEvent() === 'submission.created' ? 'created' : 'completed'), [], 'admin', $locale),
            'url' => $attempt->getUrl(),
            'result' => $attempt->isSuccessful()
                ? $this->translator->trans('yiggle_form_wizard.webhook.attempts.ok', [
                    '{status}' => $attempt->getStatusCode(),
                ], 'admin', $locale)
                : $this->translator->trans('yiggle_form_wizard.webhook.attempts.failed', [
                    '{error}' => $attempt->getError() ?? (string) $attempt->getStatusCode(),
                ], 'admin', $locale),
            'reference' => $attempt->getSubmissionUuid(),
            'duration' => $attempt->getDurationMs() . ' ms',
        ], $this->attempts->latestForForm($form->getUuid()));

        return new JsonResponse([
            '_embedded' => [
                WebhookAdminKeys::RESOURCE_KEY_ATTEMPTS => $rows,
            ],
            'total' => \count($rows),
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
