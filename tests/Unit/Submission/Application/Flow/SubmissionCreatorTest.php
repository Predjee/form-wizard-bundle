<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Application\Flow;

use PHPUnit\Framework\TestCase;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\Receipt;
use Yiggle\Hive\Payment\Application\PaymentInitiatorInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Submission\Application\Flow\SubmissionCreator;
use Yiggle\Hive\Submission\Application\Flow\SubmissionFlowData;
use Yiggle\Hive\Submission\Domain\Event\SubmissionCreatedEvent;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;
use Yiggle\Hive\Tests\Support\Payment\BuildsPaymentCompletionGate;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;

final class SubmissionCreatorTest extends TestCase
{
    use BuildsPaymentCompletionGate;

    public function testItCreatesCompletedSubmissionWhenNoPaymentRequired(): void
    {
        $priceCalculator = $this->createStub(PriceCalculatorInterface::class);
        $priceCalculator->method('getReceipt')
            ->willReturn(new Receipt(lines: [], totalInCents: 0));

        $repo = $this->createMock(SubmissionRepositoryInterface::class);

        $bus = $this->createMock(EventDispatcherInterface::class);

        $wizard = $this->createStub(FormInterface::class);
        $wizard->method('getUuid')->willReturn('w-1');

        $data = new SubmissionFlowData();
        $data->steps = [
            'step-1' => [
                'email' => 'customer@example.com',
            ],
        ];

        $repo->expects(self::once())->method('save');

        $bus->expects(self::once())
            ->method('dispatch')
            ->with(self::callback(
                static fn (object $e): bool =>
                    $e instanceof SubmissionCreatedEvent
            ));

        $creator = new SubmissionCreator(
            priceCalculator: $priceCalculator,
            submissions: $repo,
            eventDispatcher: $bus,
            conditionEvaluator: $this->createConfiguredStub(\Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface::class, [
                'visibleFields' => new \Yiggle\Hive\Form\Domain\Condition\VisibilityMap([
                    'step-1' => [
                        'email' => true,
                    ],
                ]),
            ]),
            completionGate: $this->paymentCompletionGate($this->createStub(PaymentInitiatorInterface::class), new InMemoryFormPaymentSettings()),
        );

        $result = $creator->create($wizard, $data, 'EUR');

        $submission = $result['submission'];
        self::assertSame($wizard, $submission->getForm());
        self::assertSame($data->steps, $submission->getData());
        self::assertSame(0, $submission->getTotalAmountCents());
        self::assertSame('EUR', $submission->getCurrency());
        self::assertSame(SubmissionStatus::Completed, $submission->getStatus());
        self::assertFalse($result['held']);
    }

    public function testItCreatesPendingSubmissionWhenPaymentRequiredAndReceiptPositive(): void
    {
        $priceCalculator = $this->createStub(PriceCalculatorInterface::class);
        $priceCalculator->method('getReceipt')
            ->willReturn(new Receipt(lines: [], totalInCents: 500));

        $repo = $this->createMock(SubmissionRepositoryInterface::class);

        $bus = $this->createStub(EventDispatcherInterface::class);

        $wizard = $this->createStub(FormInterface::class);
        $wizard->method('getUuid')->willReturn('w-2');
        $paymentSettings = InMemoryFormPaymentSettings::with($wizard, new PaymentSettings(PaymentMode::Online, 'mollie'));

        $data = new SubmissionFlowData();
        $data->steps = [
            'step-1' => [
                'email' => 'customer@example.com',
            ],
        ];

        $repo->expects(self::once())->method('save');

        $creator = new SubmissionCreator(
            priceCalculator: $priceCalculator,
            submissions: $repo,
            eventDispatcher: $bus,
            conditionEvaluator: $this->createConfiguredStub(\Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface::class, [
                'visibleFields' => new \Yiggle\Hive\Form\Domain\Condition\VisibilityMap([
                    'step-1' => [
                        'email' => true,
                    ],
                ]),
            ]),
            completionGate: $this->paymentCompletionGate($this->createStub(PaymentInitiatorInterface::class), $paymentSettings),
        );

        $result = $creator->create($wizard, $data, 'EUR');

        self::assertSame(500, $result['submission']->getTotalAmountCents());
        self::assertSame(SubmissionStatus::AwaitingPayment, $result['submission']->getStatus());
        self::assertTrue($result['held']);
    }
}
