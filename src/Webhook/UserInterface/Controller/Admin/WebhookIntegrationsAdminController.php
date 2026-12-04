<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\UserInterface\Controller\Admin;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\SecuredControllerInterface;
use Sulu\Messenger\Infrastructure\Symfony\Messenger\FlushMiddleware\EnableFlushStamp;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAccessInterface;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Shared\Application\Check\HandlesSynchronously;
use Yiggle\FormWizardBundle\Webhook\Application\Admin\Message\RotateWebhookSecretMessage;
use Yiggle\FormWizardBundle\Webhook\Application\Admin\Message\SendWebhookTestMessage;
use Yiggle\FormWizardBundle\Webhook\Application\Admin\WebhookAdminKeys;
use Yiggle\FormWizardBundle\Webhook\Application\Admin\WebhookDeliverySummary;
use Yiggle\FormWizardBundle\Webhook\Application\Admin\WebhookNotFound;
use Yiggle\FormWizardBundle\Webhook\Application\Delivery\WebhookDeliveryResult;
use Yiggle\FormWizardBundle\Webhook\Domain\Repository\WebhookAttemptRepositoryInterface;

/**
 * @internal The webhook cards on the settings tab: recent deliveries per webhook, test messages and secret rotation. Writes go as
 *           messages over `sulu_message_bus` (ADR 003); POST routes need EDIT on integrations.
 */
final class WebhookIntegrationsAdminController extends AbstractController implements SecuredControllerInterface
{
    use HandlesSynchronously;

    public function __construct(
        private readonly WizardFormRepositoryInterface $forms,
        private readonly WebhookAttemptRepositoryInterface $attempts,
        private readonly FormAccessInterface $formAccess,
        #[Autowire(service: 'sulu_message_bus')]
        MessageBusInterface $messageBus,
    ) {
        $this->messageBus = $messageBus;
    }

    #[Route('/admin/api/fw/forms/{id}/webhook-deliveries', name: 'fw_webhook_deliveries', methods: ['GET'])]
    public function deliveries(string $id): JsonResponse
    {
        $this->formAccess->isGranted($id, WebhookAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW) || throw new AccessDeniedHttpException();
        $form = $this->forms->findByUuid($id) ?? throw new NotFoundHttpException();

        return new JsonResponse([
            'webhooks' => (object) WebhookDeliverySummary::of($this->attempts->latestForForm($form->getUuid())),
        ]);
    }

    #[Route('/admin/api/fw/forms/{id}/webhooks/{webhookId}/test', name: 'fw_webhook_test', methods: ['POST'])]
    public function test(string $id, string $webhookId): JsonResponse
    {
        $this->formAccess->isGranted($id, WebhookAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT) || throw new AccessDeniedHttpException();

        try {
            $result = $this->handleSynchronously(new Envelope(new SendWebhookTestMessage($id, $webhookId)));
        } catch (WebhookNotFound) {
            throw new NotFoundHttpException();
        }
        \assert($result instanceof WebhookDeliveryResult);

        return new JsonResponse([
            'succeeded' => $result->isSuccessful(),
            'statusCode' => $result->statusCode,
            'error' => $result->error,
            'refused' => $result->refused,
            'durationMs' => $result->durationMs,
        ]);
    }

    #[Route('/admin/api/fw/forms/{id}/webhooks/{webhookId}/secret', name: 'fw_webhook_rotate_secret', methods: ['POST'])]
    public function rotateSecret(string $id, string $webhookId): JsonResponse
    {
        $this->formAccess->isGranted($id, WebhookAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT) || throw new AccessDeniedHttpException();

        try {
            $secret = $this->handleSynchronously(new Envelope(new RotateWebhookSecretMessage($id, $webhookId), [new EnableFlushStamp()]));
        } catch (WebhookNotFound) {
            throw new NotFoundHttpException();
        }
        \assert(\is_string($secret));

        return new JsonResponse([
            'secret' => $secret,
        ]);
    }

    #[\Override]
    public function getSecurityContext(): string
    {
        return WebhookAdminKeys::SECURITY_CONTEXT;
    }

    #[\Override]
    public function getLocale(Request $request): ?string
    {
        return null;
    }
}
