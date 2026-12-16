<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Payment\Infrastructure\Mollie;

use Mollie\Api\Exceptions\ApiException;
use Mollie\Api\Http\Data\Money;
use Mollie\Api\Http\Requests\CreatePaymentRefundRequest;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\Payment;
use Mollie\Api\Resources\Refund;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Ordering\Domain\Model\RefundStatus;
use Yiggle\Hive\Payment\Application\PaymentDescription;
use Yiggle\Hive\Payment\Application\ProviderPayment;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Payment\Infrastructure\Mollie\MollieProvider;
use Yiggle\Hive\Shared\Application\Check\Misconfiguration;
use Yiggle\Hive\Shared\Domain\Money\Money as Amount;
use Yiggle\Hive\Submission\Application\Security\ReturnUrlServiceInterface;
use Yiggle\Hive\Submission\Domain\Model\Submission;

final class MollieProviderTest extends TestCase
{
    #[DataProvider('enabledCases')]
    public function testEnabledFollowsTheRuntimeApiKey(?bool $enabled, ?string $apiKey, bool $expected): void
    {
        $provider = new MollieProvider(
            $this->createStub(MollieApiClient::class),
            $this->createStub(UrlGeneratorInterface::class),
            $this->createStub(ReturnUrlServiceInterface::class),
            new PaymentDescription(new IdentityTranslator()),
            enabled: $enabled,
            apiKey: $apiKey,
        );

        self::assertSame($expected, $provider->isEnabled());
    }

    /**
     * @return iterable<string, array{?bool, ?string, bool}>
     */
    public static function enabledCases(): iterable
    {
        yield 'auto with key' => [null, 'test_abc', true];
        yield 'auto with empty env' => [null, '', false];
        yield 'auto without key' => [null, null, false];
        yield 'explicitly disabled' => [false, 'test_abc', false];
        yield 'explicitly enabled' => [true, null, true];
    }

    #[DataProvider('statuses')]
    public function testProviderStatusMapping(string $status, ?string $refunded, bool $paid, PaymentStatus $expected): void
    {
        self::assertSame($expected, $this->fetch($status, $paid, $refunded)->status);
    }

    public function testAPartialRefundKeepsThePaymentPaidAndReportsTheAmount(): void
    {
        $reported = $this->fetch('paid', true, '2.50');

        self::assertSame(PaymentStatus::Completed, $reported->effectiveStatus());
        self::assertSame(250, $reported->refundedMinor);
        self::assertSame(0, $reported->chargedBackMinor);
    }

    public function testAChargebackIsReportedOnAPaidPayment(): void
    {
        $reported = $this->fetch('paid', true, null, new Money(currency: 'EUR', value: '10.00'));

        self::assertSame(PaymentStatus::Completed, $reported->status);
        self::assertSame(1000, $reported->chargedBackMinor);
        self::assertSame(PaymentStatus::ChargedBack, $reported->effectiveStatus());
    }

    public function testAnAmountInAnotherCurrencyIsNotThisPayments(): void
    {
        $reported = $this->fetch('paid', true, null, new Money(currency: 'USD', value: '10.00'));

        self::assertSame(0, $reported->chargedBackMinor);
        self::assertSame(PaymentStatus::Completed, $reported->effectiveStatus());
    }

    /**
     * @return iterable<string, array{string, ?string, bool, PaymentStatus}>
     */
    public static function statuses(): iterable
    {
        yield 'paid' => ['paid', null, true, PaymentStatus::Completed];
        yield 'full refund takes priority over paid' => ['paid', '10.00', true, PaymentStatus::Refunded];
        yield 'refund above original amount' => ['paid', '12.00', true, PaymentStatus::Refunded];
        yield 'partial refund' => ['paid', '2.00', true, PaymentStatus::Completed];
        yield 'no refunded amount' => ['paid', '0.00', true, PaymentStatus::Completed];
        yield 'open' => ['open', null, false, PaymentStatus::Open];
        yield 'pending' => ['pending', null, false, PaymentStatus::Pending];
        yield 'cancelled' => ['canceled', null, false, PaymentStatus::Cancelled];
        yield 'failed' => ['failed', null, false, PaymentStatus::Failed];
        yield 'expired' => ['expired', null, false, PaymentStatus::Expired];
        yield 'unrecognized' => ['authorized', null, false, PaymentStatus::Pending];
    }

    public function testApiFailureIsPropagatedInsteadOfReturningFailed(): void
    {
        $client = $this->createStub(MollieApiClient::class);
        $failure = $this->createStub(ApiException::class);
        $client->method('send')->willThrowException($failure);

        try {
            $this->provider($client)->fetchPayment('tr_123');
            self::fail('Expected an exception for an API failure.');
        } catch (\RuntimeException $exception) {
            self::assertSame($failure, $exception->getPrevious());
        }
    }

    public function testLocalhostWebhookWithoutPublicBaseFailsLoudly(): void
    {
        $client = $this->createMock(MollieApiClient::class);
        $client->expects(self::never())->method('send');
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('http://localhost/_hive/webhook/mollie');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(self::stringContains('webhook_url_base'));
        $submission = new Submission(new \Yiggle\Hive\Form\Domain\Model\Form(), 'localhost');
        $submission->price(1000, 'EUR');
        $payment = new SubmissionPayment($submission, 1000, 'EUR', 'mollie');

        $provider = new MollieProvider($client, $urlGenerator, $this->createStub(ReturnUrlServiceInterface::class), new PaymentDescription(new IdentityTranslator()), logger: $logger);

        $this->expectException(Misconfiguration::class);
        $this->expectExceptionMessage('webhook_url_base');
        $provider->startPayment($payment);
    }

    public function testARefusedPaymentStartIsLoggedWithItsCause(): void
    {
        $client = $this->createStub(MollieApiClient::class);
        $failure = $this->createStub(ApiException::class);
        $client->method('send')->willThrowException($failure);
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('https://shop.example/_hive/webhook/mollie');
        $returnUrls = $this->createStub(ReturnUrlServiceInterface::class);
        $returnUrls->method('buildSignedFinalUrl')->willReturn('https://shop.example/thanks');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with('Mollie refused to start a payment.', self::callback(
            static fn (array $context): bool => $context['exception'] === $failure && $context['submission'] === 'refused',
        ));
        $form = new Form('form');
        $submission = new Submission($form, 'refused');
        $submission->returnTo('https://shop.example/form');

        $provider = new MollieProvider($client, $urlGenerator, $returnUrls, new PaymentDescription(new IdentityTranslator()), logger: $logger);

        self::assertNull($provider->startPayment(new SubmissionPayment($submission, 1000, 'EUR', 'mollie')));
    }

    public function testARefundSendsTheAmountAndTheIdempotencyKey(): void
    {
        $client = $this->createMock(MollieApiClient::class);
        $refund = new Refund($client);
        $refund->id = 're_123';
        $refund->status = 'pending';
        $client->expects(self::once())->method('setIdempotencyKey')->with('dialog-key')->willReturnSelf();
        $client->expects(self::once())->method('send')->with(self::equalTo(new CreatePaymentRefundRequest('tr_paid', '', new Money(currency: 'EUR', value: '9.00'))))->willReturn($refund);

        $answer = $this->provider($client)->refund($this->paidPayment(), new Amount(900, 'EUR'), 'dialog-key');

        self::assertSame('re_123', $answer->reference);
        self::assertSame(RefundStatus::Pending, $answer->status);
    }

    #[DataProvider('refundStatuses')]
    public function testRefundStatusMapping(string $status, RefundStatus $expected): void
    {
        $client = $this->createStub(MollieApiClient::class);
        $refund = new Refund($client);
        $refund->status = $status;
        $client->method('send')->willReturn($refund);

        self::assertSame($expected, $this->provider($client)->fetchRefundStatus($this->paidPayment(), 're_123'));
    }

    /**
     * @return iterable<string, array{string, RefundStatus}>
     */
    public static function refundStatuses(): iterable
    {
        yield 'queued' => ['queued', RefundStatus::Pending];
        yield 'pending' => ['pending', RefundStatus::Pending];
        yield 'processing' => ['processing', RefundStatus::Pending];
        yield 'refunded' => ['refunded', RefundStatus::Refunded];
        yield 'failed' => ['failed', RefundStatus::Failed];
        yield 'canceled' => ['canceled', RefundStatus::Failed];
    }

    public function testARefusedRefundIsReportedAsAFailure(): void
    {
        $client = $this->createStub(MollieApiClient::class);
        $client->method('setIdempotencyKey')->willReturnSelf();
        $failure = $this->createStub(ApiException::class);
        $client->method('send')->willThrowException($failure);

        try {
            $this->provider($client)->refund($this->paidPayment(), new Amount(900, 'EUR'), 'dialog-key');
            self::fail('Expected an exception for a refused refund.');
        } catch (\RuntimeException $exception) {
            self::assertSame($failure, $exception->getPrevious());
        }
    }

    private function paidPayment(): SubmissionPayment
    {
        return new SubmissionPayment(new Submission(new \Yiggle\Hive\Form\Domain\Model\Form(), 'paid'), 2800, 'EUR', 'mollie')->recordCheckout('tr_paid');
    }

    private function fetch(string $status, bool $paid, ?string $refunded, ?Money $chargedBack = null): ProviderPayment
    {
        $client = $this->createStub(MollieApiClient::class);
        $payment = new Payment($client);
        $payment->status = $status;
        $payment->paidAt = $paid ? '2026-10-30T10:00:00+00:00' : null;
        $payment->amount = new Money(currency: 'EUR', value: '10.00');
        $payment->amountRefunded = $refunded !== null ? new Money(currency: 'EUR', value: $refunded) : null;
        $payment->amountChargedBack = $chargedBack;
        $client->method('send')->willReturn($payment);

        return $this->provider($client)->fetchPayment('tr_123');
    }

    private function provider(MollieApiClient $client): MollieProvider
    {
        return new MollieProvider(
            $client,
            $this->createStub(UrlGeneratorInterface::class),
            $this->createStub(ReturnUrlServiceInterface::class),
            new PaymentDescription(new IdentityTranslator()),
        );
    }
}
