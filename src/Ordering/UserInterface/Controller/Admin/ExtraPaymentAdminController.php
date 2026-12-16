<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\UserInterface\Controller\Admin;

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
use Yiggle\Hive\Ordering\Application\Admin\ExtraPayment\ExtraPaymentKind;
use Yiggle\Hive\Ordering\Application\Admin\Message\RefundExtraPaymentMessage;
use Yiggle\Hive\Ordering\Application\Admin\OrderingAdminKeys;
use Yiggle\Hive\Ordering\Application\ExtraPayment\ExtraPaymentsInterface;
use Yiggle\Hive\Ordering\Application\Refund\RefundNotPossible;
use Yiggle\Hive\Ordering\Domain\Model\Refund;
use Yiggle\Hive\Ordering\Domain\Model\RefundStatus;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Shared\Application\Check\HandlesSynchronously;
use Yiggle\Hive\Shared\Application\Money\MoneyFormatter;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

/**
 * @internal The *Send back* dialog of an extra payment: what goes back, and sending it back as a message over
 *           `sulu_message_bus`. Both need view on the submissions and edit on the payments, checked per form.
 *           The amount is always the payment's own; the browser never sends one.
 */
final class ExtraPaymentAdminController extends AbstractController
{
    use HandlesSynchronously;

    private const string DOMAIN = 'admin';

    private const string KEY_PATTERN = '/^[A-Za-z0-9-]{1,64}$/';

    private const string PATH = '/admin/api/hive/submissions/{uuid}/extra-payments/{paymentId}';

    public function __construct(
        private readonly SubmissionRepositoryInterface $submissions,
        private readonly ExtraPaymentsInterface $extraPayments,
        private readonly FormAccessInterface $formAccess,
        private readonly MoneyFormatter $money,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'sulu_message_bus')]
        MessageBusInterface $messageBus,
    ) {
        $this->messageBus = $messageBus;
    }

    #[Route(self::PATH, name: 'hive_extra_payment_options', methods: ['GET'])]
    public function options(string $uuid, string $paymentId, Request $request): JsonResponse
    {
        $submission = $this->submission($uuid);
        $payment = $this->extraPayment($submission, $paymentId) ?? throw new NotFoundHttpException();

        return new JsonResponse([
            'amount' => $payment->getAmountMinor(),
            'currency' => $payment->getCurrency(),
            'locale' => $request->getLocale(),
            'kind' => ExtraPaymentKind::of($submission)->value,
        ]);
    }

    #[Route(self::PATH, name: OrderingAdminKeys::EXTRA_PAYMENT_ROUTE, methods: ['POST'])]
    public function sendBack(string $uuid, string $paymentId, Request $request): JsonResponse
    {
        $this->submission($uuid);
        $key = $request->toArray()['idempotencyKey'] ?? null;
        if (! \is_string($key) || preg_match(self::KEY_PATTERN, $key) !== 1) {
            return new JsonResponse([
                'message' => 'A refund needs an idempotency key of letters, digits and dashes.',
            ], Response::HTTP_BAD_REQUEST);
        }
        $locale = $request->getLocale();

        try {
            $refund = $this->handleSynchronously(new Envelope(new RefundExtraPaymentMessage($uuid, $paymentId, $key), [new EnableFlushStamp()]));
        } catch (RefundNotPossible $exception) {
            return new JsonResponse([
                'message' => $this->translator->trans($exception->getMessage(), [], self::DOMAIN, $locale),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (! $refund instanceof Refund) {
            throw new \LogicException(\sprintf('"%s" must be handled synchronously and return the refund.', RefundExtraPaymentMessage::class));
        }

        return new JsonResponse([
            'status' => $refund->getStatus()->value,
            'message' => $this->translator->trans(
                'yiggle_hive.commerce.extra_payment.dialog.' . ($refund->getStatus() === RefundStatus::Refunded ? 'done' : 'on_its_way'),
                [
                    '%amount%' => $this->money->format($refund->getAmountMinor(), $refund->getAmount()->currency, $locale),
                ],
                self::DOMAIN,
                $locale,
            ),
        ]);
    }

    private function submission(string $uuid): SubmissionInterface
    {
        $submission = $this->submissions->findByUuid($uuid) ?? throw new NotFoundHttpException();
        $formUuid = $submission->getForm()->getUuid();
        if (! $this->formAccess->isGranted($formUuid, SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)
            || ! $this->formAccess->isGranted($formUuid, PaymentAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)
            || ! $this->formAccess->isGranted($formUuid, PaymentAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT)) {
            throw new AccessDeniedHttpException();
        }

        return $submission;
    }

    private function extraPayment(SubmissionInterface $submission, string $paymentId): ?SubmissionPaymentInterface
    {
        foreach ($this->extraPayments->ofSubmissions([$submission->getUuid()])[$submission->getUuid()] ?? [] as $payment) {
            if ($payment->getId() === $paymentId) {
                return $payment;
            }
        }

        return null;
    }
}
