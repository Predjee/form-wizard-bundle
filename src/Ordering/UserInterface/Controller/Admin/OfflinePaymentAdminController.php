<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\UserInterface\Controller\Admin;

use Psr\Clock\ClockInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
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
use Yiggle\Hive\Notification\Application\Mail\Confirmation\ConfirmationResender;
use Yiggle\Hive\Ordering\Application\Admin\Message\ReceiveOfflinePaymentMessage;
use Yiggle\Hive\Ordering\Application\Admin\Message\UndoOfflinePaymentMessage;
use Yiggle\Hive\Ordering\Application\Invoice\InvoiceIssuer;
use Yiggle\Hive\Ordering\Application\OfflinePayment\OfflinePaymentNotPossible;
use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Ordering\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Shared\Application\Check\HandlesSynchronously;
use Yiggle\Hive\Shared\Application\Money\MoneyFormatter;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

/**
 * @internal The *Mark as paid…* dialog of the inbox and its undo: what marking an order paid leads to, and both
 *           changes as messages over `sulu_message_bus`. All need view and edit on the submissions of the form.
 *           The invoice reaches the customer as a link in the confirmation, so on request that goes out again.
 */
final class OfflinePaymentAdminController extends AbstractController
{
    use HandlesSynchronously;

    private const string DOMAIN = 'admin';

    private const string DAY_FORMAT = 'Y-m-d';

    public function __construct(
        private readonly SubmissionRepositoryInterface $submissions,
        private readonly OrderRepositoryInterface $orders,
        private readonly InvoiceIssuer $invoices,
        private readonly FormAccessInterface $formAccess,
        private readonly MoneyFormatter $money,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
        private readonly ConfirmationResender $confirmations,
        #[Autowire(service: 'sulu_message_bus')]
        MessageBusInterface $messageBus,
        #[Autowire(param: 'yiggle_hive.commerce.invoices.enabled')]
        private readonly bool $invoicesEnabled = false,
    ) {
        $this->messageBus = $messageBus;
    }

    #[Route('/admin/api/hive/submissions/{uuid}/offline-payment', name: 'hive_offline_payment_options', methods: ['GET'])]
    public function options(string $uuid, Request $request): JsonResponse
    {
        $order = $this->order($uuid);

        return new JsonResponse([
            'amount' => $order->getTotal()->minor,
            'currency' => $order->getCurrency(),
            'locale' => $request->getLocale(),
            'placedOn' => $order->getPlacedAt()->format(self::DAY_FORMAT),
            'today' => $this->clock->now()->format(self::DAY_FORMAT),
            'consequences' => [
                'invoice' => $this->sendsInvoice($order),
            ],
        ]);
    }

    #[Route('/admin/api/hive/submissions/{uuid}/offline-payment', name: 'hive_offline_payment', methods: ['POST'])]
    public function receive(string $uuid, Request $request): JsonResponse
    {
        $order = $this->order($uuid);
        $payload = $request->toArray();
        $raw = $payload['receivedOn'] ?? null;
        $day = \is_string($raw) ? \DateTimeImmutable::createFromFormat('!' . self::DAY_FORMAT, $raw) : false;
        if ($day === false || $day->format(self::DAY_FORMAT) !== $raw) {
            return new JsonResponse([
                'message' => 'receivedOn must be a date as YYYY-MM-DD.',
            ], Response::HTTP_BAD_REQUEST);
        }
        $sendInvoice = $payload['sendInvoice'] ?? false;
        if (! \is_bool($sendInvoice)) {
            return new JsonResponse([
                'message' => 'sendInvoice must be true or false.',
            ], Response::HTTP_BAD_REQUEST);
        }
        $locale = $request->getLocale();

        try {
            $received = $this->handleSynchronously(new Envelope(new ReceiveOfflinePaymentMessage($uuid, $day), [new EnableFlushStamp()]));
        } catch (OfflinePaymentNotPossible $exception) {
            return $this->refused($exception, $locale);
        }
        $messages = [$this->trans('done', [
            '%amount%' => $this->money->format($order->getTotal()->minor, $order->getCurrency(), $locale),
        ], $locale)];
        if ($received === true && $sendInvoice && $this->sendsInvoice($order)) {
            $result = $this->confirmations->resend($order->getSubmission());
            $messages[] = $this->translator->trans('yiggle_hive.submission.inbox.resend.' . $result->value, [], self::DOMAIN, $locale);
        }

        return new JsonResponse([
            'message' => implode(' ', $messages),
        ]);
    }

    #[Route('/admin/api/hive/submissions/{uuid}/offline-payment/undo', name: 'hive_offline_payment_undo', methods: ['POST'])]
    public function undo(string $uuid, Request $request): JsonResponse
    {
        $this->order($uuid);
        $locale = $request->getLocale();

        try {
            $this->handleSynchronously(new Envelope(new UndoOfflinePaymentMessage($uuid), [new EnableFlushStamp()]));
        } catch (OfflinePaymentNotPossible $exception) {
            return $this->refused($exception, $locale);
        }

        return new JsonResponse([
            'message' => $this->trans('undone', [], $locale),
        ]);
    }

    private function order(string $uuid): OrderInterface
    {
        $submission = $this->submissions->findByUuid($uuid) ?? throw new NotFoundHttpException();
        $formUuid = $submission->getForm()->getUuid();
        if (! $this->formAccess->isGranted($formUuid, SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)
            || ! $this->formAccess->isGranted($formUuid, SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT)) {
            throw new AccessDeniedHttpException();
        }

        return $this->orders->findBySubmission($submission) ?? throw new NotFoundHttpException();
    }

    private function sendsInvoice(OrderInterface $order): bool
    {
        return $this->invoicesEnabled && $this->invoices->invoicesOnPayment($order->getSubmission()->getForm());
    }

    private function refused(OfflinePaymentNotPossible $exception, string $locale): JsonResponse
    {
        return new JsonResponse([
            'message' => $this->translator->trans($exception->getMessage(), [], self::DOMAIN, $locale),
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function trans(string $key, array $parameters, string $locale): string
    {
        return $this->translator->trans('yiggle_hive.commerce.offline_payment.' . $key, $parameters, self::DOMAIN, $locale);
    }
}
