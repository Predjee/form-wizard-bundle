<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\UserInterface\Controller\Admin;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Messenger\Infrastructure\Symfony\Messenger\FlushMiddleware\EnableFlushStamp;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\Hive\Commerce\Application\Admin\Message\RefundOrderMessage;
use Yiggle\Hive\Commerce\Application\Refund\OrderRefunds;
use Yiggle\Hive\Commerce\Application\Refund\RefundableLines;
use Yiggle\Hive\Commerce\Application\Refund\RefundNotPossible;
use Yiggle\Hive\Commerce\Domain\Mail\StatusMailType;
use Yiggle\Hive\Commerce\Domain\Model\Invoice;
use Yiggle\Hive\Commerce\Domain\Model\Order;
use Yiggle\Hive\Commerce\Domain\Model\Refund;
use Yiggle\Hive\Commerce\Domain\Model\RefundStatus;
use Yiggle\Hive\Commerce\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Shared\Application\Check\HandlesSynchronously;
use Yiggle\Hive\Shared\Application\Money\MoneyFormatter;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;
use Yiggle\Hive\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * @internal The refund dialog of the inbox (FW-990): what can be refunded, a side-effect-free preview of the amount
 *           for a selection, and the refund itself as a message over `sulu_message_bus` (ADR 003). All three need
 *           edit on the payment security context and view on the submissions, both checked per form (ADR 006).
 *           The amount is always worked out here from the selected rows; the browser never sends one.
 */
final class RefundAdminController extends AbstractController
{
    use HandlesSynchronously;

    private const string DOMAIN = 'admin';

    private const string KEY_PATTERN = '/^[A-Za-z0-9-]{1,64}$/';

    public function __construct(
        private readonly WizardSubmissionRepositoryInterface $submissions,
        private readonly OrderRepositoryInterface $orders,
        private readonly OrderRefunds $orderRefunds,
        private readonly RefundableLines $lines,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly FormAccessInterface $formAccess,
        private readonly MoneyFormatter $money,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'sulu_message_bus')]
        MessageBusInterface $messageBus,
        private readonly ?SubmissionReservations $reservations = null,
    ) {
        $this->messageBus = $messageBus;
    }

    #[Route('/admin/api/hive/submissions/{uuid}/refund', name: 'hive_refund_options', methods: ['GET'])]
    public function options(string $uuid, Request $request): JsonResponse
    {
        $order = $this->refundableOrder($uuid);
        $mail = $order->getSubmission()->getForm()->getMailSettings()->getStatusMail(StatusMailType::PaymentRefunded);

        return new JsonResponse([
            'currency' => $order->getCurrency(),
            'locale' => $request->getLocale(),
            'lines' => array_map(static fn (array $row): array => [
                'key' => $row['position'],
                'label' => $row['label'],
                'quantity' => $row['quantity'],
                'left' => $row['left'],
            ], $this->lines->rows($order)),
            'consequences' => [
                'creditNote' => $this->invoices->findByIssueKey($order, Invoice::INVOICE_KEY) !== null,
                'mail' => $mail->enabled,
            ],
            // Places the submission holds and the dialog may give to someone else; 0 hides that choice.
            'places' => $this->reservations?->heldPlaces($order->getSubmission()) ?? 0,
        ]);
    }

    #[Route('/admin/api/hive/submissions/{uuid}/refund/preview', name: 'hive_refund_preview', methods: ['GET'])]
    public function preview(string $uuid, Request $request): JsonResponse
    {
        $order = $this->refundableOrder($uuid);
        $quantities = $this->quantities($request->query->all()['quantities'] ?? null);
        $locale = $request->getLocale();

        try {
            $plan = $this->orderRefunds->preview($order, $this->selection($order, $quantities));
        } catch (RefundNotPossible $exception) {
            return $this->refused($exception, $locale);
        }
        $amount = $this->money->format($plan->amount->cents, $plan->amount->currency, $locale);

        return new JsonResponse([
            'amount' => $plan->amount->cents,
            'currency' => $plan->amount->currency,
            'locale' => $locale,
            'sentence' => $this->trans('dialog.amount_sentence', [
                '%amount%' => $amount,
            ], $locale),
            'completesOrder' => $plan->completesOrder,
        ]);
    }

    #[Route('/admin/api/hive/submissions/{uuid}/refund', name: 'hive_refund', methods: ['POST'])]
    public function refund(string $uuid, Request $request): JsonResponse
    {
        $order = $this->refundableOrder($uuid);
        $payload = $request->toArray();
        $key = $payload['idempotencyKey'] ?? null;
        if (! \is_string($key) || preg_match(self::KEY_PATTERN, $key) !== 1) {
            return new JsonResponse([
                'message' => 'A refund needs an idempotency key of letters, digits and dashes.',
            ], Response::HTTP_BAD_REQUEST);
        }
        $quantities = $this->quantities($payload['quantities'] ?? null);
        $releasePlaces = $payload['releasePlaces'] ?? false;
        if (! \is_bool($releasePlaces)) {
            return new JsonResponse([
                'message' => 'releasePlaces must be true or false.',
            ], Response::HTTP_BAD_REQUEST);
        }
        $releasePlaces = $releasePlaces && ($this->reservations?->heldPlaces($order->getSubmission()) ?? 0) > 0;
        $locale = $request->getLocale();

        try {
            $refund = $this->handleSynchronously(new Envelope(
                new RefundOrderMessage($uuid, $key, $this->selection($order, $quantities), $releasePlaces),
                [new EnableFlushStamp()],
            ));
        } catch (RefundNotPossible $exception) {
            return $this->refused($exception, $locale);
        }
        if (! $refund instanceof Refund) {
            throw new \LogicException(\sprintf('"%s" must be handled synchronously and return the refund.', RefundOrderMessage::class));
        }

        return new JsonResponse([
            'status' => $refund->getStatus()->value,
            'message' => $this->trans($refund->getStatus() === RefundStatus::Refunded ? 'dialog.done' : 'dialog.on_its_way', [
                '%amount%' => $this->money->format($refund->getAmountCents(), $refund->getAmount()->currency, $locale),
            ], $locale),
        ]);
    }

    /**
     * The order behind the submission, for an editor who may refund on its form.
     */
    private function refundableOrder(string $uuid): Order
    {
        $submission = $this->submissions->findByUuid($uuid) ?? throw new NotFoundHttpException();
        $formUuid = $submission->getForm()->getUuid();
        if (! $this->formAccess->isGranted($formUuid, SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)
            || ! $this->formAccess->isGranted($formUuid, CommerceAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)
            || ! $this->formAccess->isGranted($formUuid, CommerceAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT)) {
            throw new AccessDeniedHttpException();
        }

        return $this->orders->findBySubmission($submission) ?? throw new NotFoundHttpException();
    }

    /**
     * @return array<int, int>|null quantity per row position; null for everything that is left
     */
    private function quantities(mixed $raw): ?array
    {
        if ($raw === null) {
            return null;
        }
        if (! \is_array($raw)) {
            throw new BadRequestHttpException('The quantities must be a map of row to quantity.');
        }

        $quantities = [];
        foreach ($raw as $position => $quantity) {
            $quantity = \is_string($quantity) && ctype_digit($quantity) ? (int) $quantity : $quantity;
            if (! \is_int($position) || ! \is_int($quantity) || $quantity < 0) {
                throw new BadRequestHttpException('The quantities must be a map of row to quantity.');
            }
            $quantities[$position] = $quantity;
        }

        return $quantities;
    }

    /**
     * @param array<int, int>|null $quantities
     *
     * @return array<int, int>|null
     *
     * @throws RefundNotPossible
     */
    private function selection(Order $order, ?array $quantities): ?array
    {
        return $quantities === null ? null : $this->lines->selection($order, $quantities);
    }

    private function refused(RefundNotPossible $exception, string $locale): JsonResponse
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
        return $this->translator->trans('yiggle_hive.commerce.refund.' . $key, $parameters, self::DOMAIN, $locale);
    }
}
