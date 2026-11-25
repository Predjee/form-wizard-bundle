<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Payment;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentCompletionGate;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\WizardPaymentInitiatorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionStartFailed;
use Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionStatus;
use Yiggle\FormWizardBundle\Submission\Application\Completion\DirectCompletionGate;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\BuildsPaymentCompletionGate;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryFormPaymentSettings;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemorySubmissionPayments;

#[CoversClass(PaymentCompletionGate::class)]
#[CoversClass(DirectCompletionGate::class)]
final class PaymentCompletionGateTest extends TestCase
{
    use BuildsPaymentCompletionGate;

    private InMemoryFormPaymentSettings $paymentSettings;

    #[\Override]
    protected function setUp(): void
    {
        $this->paymentSettings = new InMemoryFormPaymentSettings();
    }

    #[DataProvider('holdCases')]
    public function testHoldsOnlyAPositiveTotalOnAFormThatTakesPayments(PaymentMode $mode, ?int $total, bool $expected): void
    {
        [$wizard, $submission] = $this->submission($mode, $total);
        $gate = $this->paymentCompletionGate($this->createStub(WizardPaymentInitiatorInterface::class), $this->paymentSettings);

        self::assertSame($expected, $gate->holds($wizard, $submission));
        self::assertFalse(new DirectCompletionGate()->holds($wizard, $submission));
    }

    /**
     * @return iterable<string, array{PaymentMode, ?int, bool}>
     */
    public static function holdCases(): iterable
    {
        yield 'required with total' => [PaymentMode::Required, 500, true];
        yield 'afterward with total' => [PaymentMode::Afterward, 500, true];
        yield 'required, free' => [PaymentMode::Required, 0, false];
        yield 'required, no total' => [PaymentMode::Required, null, false];
        yield 'no payments' => [PaymentMode::None, 500, false];
    }

    public function testStartReturnsTheCheckoutUrl(): void
    {
        [$wizard, $submission] = $this->submission(PaymentMode::Required, 500);
        $initiator = $this->createMock(WizardPaymentInitiatorInterface::class);
        $initiator->expects(self::once())->method('startPayment')->with($wizard, $submission)->willReturn('https://pay.example');

        self::assertSame('https://pay.example', $this->paymentCompletionGate($initiator, $this->paymentSettings)->start($wizard, $submission));
    }

    public function testStartFailureIsWrappedWithTheSubmissionReference(): void
    {
        [$wizard, $submission] = $this->submission(PaymentMode::Required, 500);
        $failure = new \RuntimeException('Provider unavailable.');
        $initiator = $this->createStub(WizardPaymentInitiatorInterface::class);
        $initiator->method('startPayment')->willThrowException($failure);

        try {
            $this->paymentCompletionGate($initiator, $this->paymentSettings)->start($wizard, $submission);
            self::fail('Expected payment initiation to fail.');
        } catch (CompletionStartFailed $exception) {
            self::assertSame('submission', $exception->submissionUuid);
            self::assertSame($failure, $exception->getPrevious());
        }
    }

    #[DataProvider('statusCases')]
    public function testStatusMapsTheLatestPaymentToANeutralStatus(?PaymentStatus $payment, CompletionStatus $expected): void
    {
        [, $submission] = $this->submission(PaymentMode::Required, 500);
        $payments = new InMemorySubmissionPayments();
        if ($payment !== null) {
            $attempt = new SubmissionPayment($submission, 500, 'EUR', 'fake');
            $attempt->transitionTo($payment);
            $payments->add($attempt);
        }
        $submissions = $this->createStub(WizardSubmissionRepositoryInterface::class);
        $submissions->method('findByUuid')->willReturn($submission);

        $gate = $this->paymentCompletionGate($this->createStub(WizardPaymentInitiatorInterface::class), $this->paymentSettings, $submissions, $payments);

        self::assertSame($expected, $gate->status($submission));
        self::assertSame(CompletionStatus::Pending, new DirectCompletionGate()->status($submission));
    }

    /**
     * @return iterable<string, array{?PaymentStatus, CompletionStatus}>
     */
    public static function statusCases(): iterable
    {
        yield 'no attempt' => [null, CompletionStatus::Pending];
        yield 'open' => [PaymentStatus::Open, CompletionStatus::Pending];
        yield 'completed' => [PaymentStatus::Completed, CompletionStatus::Completed];
        yield 'cancelled' => [PaymentStatus::Cancelled, CompletionStatus::Cancelled];
        yield 'failed' => [PaymentStatus::Failed, CompletionStatus::Failed];
        yield 'expired' => [PaymentStatus::Expired, CompletionStatus::Expired];
    }

    /**
     * @return array{WizardForm, WizardSubmission}
     */
    private function submission(PaymentMode $mode, ?int $total): array
    {
        $wizard = new WizardForm('wizard');
        $this->paymentSettings->save($wizard, new PaymentSettings(paymentMode: $mode));
        $submission = new WizardSubmission('submission');
        $submission->setForm($wizard);
        $submission->setTotalAmountCents($total);

        return [$wizard, $submission];
    }
}
