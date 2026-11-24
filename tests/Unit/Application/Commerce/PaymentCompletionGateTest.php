<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Application\Commerce;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Application\Service\DirectCompletionGate;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentCompletionGate;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentInitiationFailed;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\WizardPaymentInitiatorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Domain\Entity\WizardForm;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Unit\Commerce\InMemoryFormPaymentSettings;

#[CoversClass(PaymentCompletionGate::class)]
#[CoversClass(DirectCompletionGate::class)]
final class PaymentCompletionGateTest extends TestCase
{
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
        $gate = new PaymentCompletionGate($this->createStub(WizardPaymentInitiatorInterface::class), $this->paymentSettings);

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

        self::assertSame('https://pay.example', new PaymentCompletionGate($initiator, $this->paymentSettings)->start($wizard, $submission));
    }

    public function testStartFailureIsWrappedWithTheSubmissionReference(): void
    {
        [$wizard, $submission] = $this->submission(PaymentMode::Required, 500);
        $failure = new \RuntimeException('Provider unavailable.');
        $initiator = $this->createStub(WizardPaymentInitiatorInterface::class);
        $initiator->method('startPayment')->willThrowException($failure);

        try {
            new PaymentCompletionGate($initiator, $this->paymentSettings)->start($wizard, $submission);
            self::fail('Expected payment initiation to fail.');
        } catch (PaymentInitiationFailed $exception) {
            self::assertSame('submission', $exception->submissionUuid);
            self::assertSame($failure, $exception->getPrevious());
        }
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
