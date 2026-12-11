<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\UserInterface\Webhook\Controller\Admin;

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
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Notification\Application\Webhook\Admin\Message\RotateWebhookSecretMessage;
use Yiggle\Hive\Notification\Application\Webhook\Admin\Message\SendWebhookTestMessage;
use Yiggle\Hive\Notification\Application\Webhook\Admin\WebhookAdminKeys;
use Yiggle\Hive\Notification\Application\Webhook\Admin\WebhookDeliverySummary;
use Yiggle\Hive\Notification\Application\Webhook\Admin\WebhookNotFound;
use Yiggle\Hive\Notification\Application\Webhook\Delivery\WebhookDeliveryResult;
use Yiggle\Hive\Notification\Domain\Repository\WebhookAttemptRepositoryInterface;
use Yiggle\Hive\Shared\Application\Check\HandlesSynchronously;

/**
 * @internal The webhook cards on the settings tab: recent deliveries per webhook, test messages and secret rotation. Writes go as
 *           messages over `sulu_message_bus`; POST routes need EDIT on integrations.
 */
final class WebhookIntegrationsAdminController extends AbstractController implements SecuredControllerInterface
{
    use HandlesSynchronously;

    public function __construct(
        private readonly FormRepositoryInterface $forms,
        private readonly WebhookAttemptRepositoryInterface $attempts,
        private readonly FormAccessInterface $formAccess,
        #[Autowire(service: 'sulu_message_bus')]
        MessageBusInterface $messageBus,
    ) {
        $this->messageBus = $messageBus;
    }

    #[Route('/admin/api/hive/forms/{id}/webhook-deliveries', name: 'hive_webhook_deliveries', methods: ['GET'])]
    public function deliveries(string $id): JsonResponse
    {
        $this->formAccess->isGranted($id, WebhookAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW) || throw new AccessDeniedHttpException();
        $form = $this->forms->findByUuid($id) ?? throw new NotFoundHttpException();

        return new JsonResponse([
            'webhooks' => (object) WebhookDeliverySummary::of($this->attempts->latestForForm($form->getUuid())),
        ]);
    }

    #[Route('/admin/api/hive/forms/{id}/webhooks/{webhookId}/test', name: 'hive_webhook_test', methods: ['POST'])]
    public function test(string $id, string $webhookId): JsonResponse
    {
        $this->formAccess->isGranted($id, WebhookAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT) || throw new AccessDeniedHttpException();

        try {
            $result = $this->handleSynchronously(new Envelope(new SendWebhookTestMessage($id, $webhookId)));
        } catch (WebhookNotFound) {
            throw new NotFoundHttpException();
        }
        $result instanceof WebhookDeliveryResult || throw new \LogicException('A webhook test returns its delivery result.');

        return new JsonResponse([
            'succeeded' => $result->isSuccessful(),
            'statusCode' => $result->statusCode,
            'error' => $result->error,
            'refused' => $result->refused,
            'durationMs' => $result->durationMs,
        ]);
    }

    #[Route('/admin/api/hive/forms/{id}/webhooks/{webhookId}/secret', name: 'hive_webhook_rotate_secret', methods: ['POST'])]
    public function rotateSecret(string $id, string $webhookId): JsonResponse
    {
        $this->formAccess->isGranted($id, WebhookAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT) || throw new AccessDeniedHttpException();

        try {
            $secret = $this->handleSynchronously(new Envelope(new RotateWebhookSecretMessage($id, $webhookId), [new EnableFlushStamp()]));
        } catch (WebhookNotFound) {
            throw new NotFoundHttpException();
        }
        \is_string($secret) || throw new \LogicException('Rotating a webhook secret returns the new secret.');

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
