<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Infrastructure\Mollie;

use Mollie\Api\Exceptions\ApiException;
use Mollie\Api\Exceptions\LogicException;
use Mollie\Api\Exceptions\MollieException;
use Mollie\Api\Http\Data\Money;
use Mollie\Api\Http\Requests\CreatePaymentRefundRequest;
use Mollie\Api\Http\Requests\CreatePaymentRequest;
use Mollie\Api\Http\Requests\GetPaymentRefundRequest;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\Payment;
use Mollie\Api\Resources\Refund;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Yiggle\Hive\Ordering\Domain\Model\RefundStatus;
use Yiggle\Hive\Payment\Application\PaymentDescription;
use Yiggle\Hive\Payment\Application\PaymentProviderInterface;
use Yiggle\Hive\Payment\Application\ProviderCheckout;
use Yiggle\Hive\Payment\Application\ProviderPayment;
use Yiggle\Hive\Payment\Application\ProviderRefund;
use Yiggle\Hive\Payment\Application\RefundingPaymentProviderInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Shared\Application\Check\Misconfiguration;
use Yiggle\Hive\Shared\Domain\Money\Currency;
use Yiggle\Hive\Shared\Domain\Money\Money as Amount;
use Yiggle\Hive\Submission\Application\Security\ReturnUrlServiceInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * @internal Built-in Mollie payment provider implementation.
 */
final readonly class MollieProvider implements PaymentProviderInterface, RefundingPaymentProviderInterface
{
    public const string ALIAS = 'mollie';

    public function __construct(
        private ?MollieApiClient $mollie,
        private UrlGeneratorInterface $urlGenerator,
        private ReturnUrlServiceInterface $returnUrlService,
        private PaymentDescription $description,
        private ?bool $enabled = true,
        private ?string $webhookUrlBase = null,
        private LoggerInterface $logger = new NullLogger(),
        private ?string $apiKey = null,
    ) {
    }

    /**
     * Null enables Mollie when an API key is set. Resolved at runtime, because the key is usually an env variable.
     */
    public static function isConfigured(?bool $enabled, ?string $apiKey): bool
    {
        return $enabled ?? trim((string) $apiKey) !== '';
    }

    #[\Override]
    public function isEnabled(): bool
    {
        return self::isConfigured($this->enabled, $this->apiKey) && $this->mollie !== null;
    }

    #[\Override]
    public function startPayment(SubmissionPaymentInterface $payment): ?ProviderCheckout
    {
        if (! $this->isEnabled()) {
            return null;
        }

        $submission = $payment->getSubmission();

        $cents = $payment->getAmountMinor();
        $currency = $payment->getCurrency();

        if ($cents <= 0) {
            return null;
        }

        $webhookUrl = $this->buildWebhookUrl();
        if ($webhookUrl === null) {
            $this->logger->error('Mollie cannot reach the payment webhook on localhost: set yiggle_hive.commerce.payment.mollie.webhook_url_base.');

            throw Misconfiguration::mollieWebhookOnLocalhost();
        }

        $redirectUrl = $this->buildRedirectUrl($submission);
        if ($redirectUrl === null) {
            return null;
        }

        try {
            $molliePayment = $this->client()->send($this->paymentRequest($submission, $cents, $currency, $redirectUrl, $webhookUrl));
        } catch (ApiException|LogicException|MollieException $exception) {
            $this->logger->error('Mollie refused to start a payment.', [
                'submission' => $submission->getUuid(),
                'exception' => $exception,
            ]);

            return null;
        }

        $checkoutUrl = $molliePayment->getCheckoutUrl();
        if (! $checkoutUrl) {
            throw new \RuntimeException('Mollie returned payment without checkout URL.');
        }
        return new ProviderCheckout($molliePayment->id, $checkoutUrl);
    }

    #[\Override]
    public function fetchPayment(string $transactionId): ProviderPayment
    {
        $transactionId = trim($transactionId);
        if ($transactionId === '') {
            throw new \InvalidArgumentException('A payment transaction ID is required.');
        }

        try {
            $payment = $this->client()->send(new GetPaymentRequest($transactionId));
            $currency = Currency::of($payment->amount->currency);
            $refunded = $this->minorOf($payment->amountRefunded, $currency);

            return new ProviderPayment(
                $this->status($payment, $refunded > 0 && $refunded >= $this->toMinor($payment->amount->value, $currency)),
                $refunded,
                $this->minorOf($payment->amountChargedBack, $currency),
            );
        } catch (ApiException $exception) {
            throw new \RuntimeException('Could not refresh payment status.', 0, $exception);
        }
    }

    private function status(Payment $payment, bool $fullyRefunded): PaymentStatus
    {
        return match (true) {
            $fullyRefunded => PaymentStatus::Refunded,
            $payment->isPaid() => PaymentStatus::Completed,
            $payment->isCanceled() => PaymentStatus::Cancelled,
            $payment->isFailed() => PaymentStatus::Failed,
            $payment->isExpired() => PaymentStatus::Expired,
            $payment->isOpen() => PaymentStatus::Open,
            $payment->isPending() => PaymentStatus::Pending,
            default => PaymentStatus::Pending,
        };
    }

    #[\Override]
    public function refund(SubmissionPaymentInterface $payment, Amount $amount, string $idempotencyKey): ProviderRefund
    {
        $paymentId = $payment->getProviderReference() ?? throw new \RuntimeException('The payment has no Mollie payment id.');
        if ($amount->currency !== $payment->getCurrency()) {
            throw new \InvalidArgumentException('A refund is made in the currency of its payment.');
        }

        try {
            $client = $this->client();
            $client->setIdempotencyKey($idempotencyKey);
            $refund = $client->send(new CreatePaymentRefundRequest(
                $paymentId,
                '',
                new Money(currency: $amount->currency, value: Currency::of($amount->currency)->toDecimal($amount->minor)),
            ));

            return new ProviderRefund($refund->id, $this->refundStatus($refund));
        } catch (ApiException|LogicException|MollieException $exception) {
            throw new \RuntimeException('Mollie did not accept the refund.', 0, $exception);
        }
    }

    #[\Override]
    public function fetchRefundStatus(SubmissionPaymentInterface $payment, string $refundReference): RefundStatus
    {
        $paymentId = $payment->getProviderReference() ?? throw new \RuntimeException('The payment has no Mollie payment id.');

        try {
            $refund = $this->client()->send(new GetPaymentRefundRequest($paymentId, $refundReference));

            return $this->refundStatus($refund);
        } catch (ApiException|LogicException|MollieException $exception) {
            throw new \RuntimeException('Could not refresh the refund status.', 0, $exception);
        }
    }

    private function paymentRequest(SubmissionInterface $submission, int $cents, string $currency, string $redirectUrl, string $webhookUrl): CreatePaymentRequest
    {
        return new CreatePaymentRequest(
            description: $this->description->for($submission),
            amount: new Money(currency: $currency, value: Currency::of($currency)->toDecimal($cents)),
            redirectUrl: $redirectUrl,
            webhookUrl: $webhookUrl,
            metadata: [
                'submission_uuid' => $submission->getUuid(),
                'created_at' => $submission->getCreatedAt()->format(\DateTimeInterface::ATOM),
            ],
        );
    }

    private function refundStatus(Refund $refund): RefundStatus
    {
        return match (true) {
            $refund->isTransferred() => RefundStatus::Refunded,
            $refund->isFailed(), $refund->isCanceled() => RefundStatus::Failed,
            default => RefundStatus::Pending,
        };
    }

    private function client(): MollieApiClient
    {
        return $this->mollie ?? throw Misconfiguration::mollieNotConfigured();
    }

    /**
     * Mollie leaves an amount out while nothing went back; an amount in another currency is not this payment's.
     */
    private function minorOf(?object $amount, Currency $currency): int
    {
        if ($amount === null || ! \is_string($amount->currency ?? null) || ! \is_string($amount->value ?? null) || $amount->currency !== $currency->code) {
            return 0;
        }

        return $this->toMinor($amount->value, $currency);
    }

    /**
     * Mollie writes an amount with exactly the currency's decimals, such as `10.00`, `1000` or `1.250`.
     */
    private function toMinor(string $value, Currency $currency): int
    {
        if (preg_match('/^\d+(?:\.\d+)?$/D', $value) !== 1 || $currency->toDecimal($currency->toMinor($value)) !== $value) {
            throw new \UnexpectedValueException('The provider returned an invalid payment amount.');
        }

        return $currency->toMinor($value);
    }

    private function buildRedirectUrl(SubmissionInterface $submission): ?string
    {
        $returnUrl = $submission->getReturnUrl();
        if (! $returnUrl) {
            return null;
        }

        return $this->returnUrlService->buildSignedFinalUrl(
            $returnUrl,
            $submission->getUuid(),
            $submission->getForm()->getUuid(),
        );
    }

    private function buildWebhookUrl(): ?string
    {
        if ($this->webhookUrlBase) {
            $path = $this->urlGenerator->generate(
                'hive_payment_webhook',
                [
                    'provider' => self::ALIAS,
                ],
                UrlGeneratorInterface::ABSOLUTE_PATH
            );

            return rtrim($this->webhookUrlBase, '/') . $path;
        }

        $absolute = $this->urlGenerator->generate(
            'hive_payment_webhook',
            [
                'provider' => self::ALIAS,
            ],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        return str_contains($absolute, 'localhost') ? null : $absolute;
    }
}
