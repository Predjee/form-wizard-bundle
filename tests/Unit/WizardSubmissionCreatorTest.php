<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\WizardPaymentInitiatorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceipt;
use Yiggle\FormWizardBundle\Submission\Application\Event\WizardSubmissionCreatedEvent;
use Yiggle\FormWizardBundle\Submission\Application\Flow\WizardFlowData;
use Yiggle\FormWizardBundle\Submission\Application\Flow\WizardSubmissionCreator;
use Yiggle\FormWizardBundle\Submission\Application\Security\ReturnUrlServiceInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionFactoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Tests\Unit\Commerce\BuildsPaymentCompletionGate;
use Yiggle\FormWizardBundle\Tests\Unit\Commerce\InMemoryFormPaymentSettings;

final class WizardSubmissionCreatorTest extends TestCase
{
    use BuildsPaymentCompletionGate;

    public function testItCreatesCompletedSubmissionWhenNoPaymentRequired(): void
    {
        $requestStack = new RequestStack();

        $returnUrlService = $this->createStub(ReturnUrlServiceInterface::class);

        $priceCalculator = $this->createStub(PriceCalculatorInterface::class);
        $priceCalculator->method('getReceipt')
            ->willReturn(new WizardReceipt(lines: [], totalInCents: 0));

        $repo = $this->createMock(WizardSubmissionRepositoryInterface::class);

        $submission = $this->createMock(WizardSubmissionInterface::class);

        $factory = $this->createStub(WizardSubmissionFactoryInterface::class);
        $factory->method('createNew')->willReturn($submission);

        $bus = $this->createMock(EventDispatcherInterface::class);

        $wizard = $this->createStub(WizardFormInterface::class);
        $wizard->method('getUuid')->willReturn('w-1');

        $data = new WizardFlowData();
        $data->steps = [
            'step-1' => [
                'email' => 'customer@example.com',
            ],
        ];

        $submission->expects(self::once())->method('setForm')->with($wizard);
        $submission->expects(self::once())->method('setData')->with($data->steps);
        $submission->expects(self::once())->method('setTotalAmountCents')->with(0);
        $submission->expects(self::once())->method('setCurrency')->with('EUR');
        $submission->expects(self::once())->method('setStatus')->with(SubmissionStatus::Completed);

        $repo->expects(self::once())->method('save')->with($submission);

        $bus->expects(self::once())
            ->method('dispatch')
            ->with(self::callback(
                static fn (object $e): bool =>
                    $e instanceof WizardSubmissionCreatedEvent
            ));

        $creator = new WizardSubmissionCreator(
            requestStack: $requestStack,
            returnUrlService: $returnUrlService,
            priceCalculator: $priceCalculator,
            submissions: $repo,
            factory: $factory,
            eventDispatcher: $bus,
            conditionEvaluator: $this->createConfiguredStub(\Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionEvaluatorInterface::class, [
                'visibleFields' => new \Yiggle\FormWizardBundle\Form\Domain\Condition\VisibilityMap([
                    'step-1' => [
                        'email' => true,
                    ],
                ]),
            ]),
            completionGate: $this->paymentCompletionGate($this->createStub(WizardPaymentInitiatorInterface::class), new InMemoryFormPaymentSettings()),
        );

        $result = $creator->create($wizard, $data, 'EUR');

        self::assertSame($submission, $result['submission']);
        self::assertFalse($result['held']);
    }

    public function testItCreatesPendingSubmissionWhenPaymentRequiredAndReceiptPositive(): void
    {
        $requestStack = new RequestStack();

        $returnUrlService = $this->createStub(ReturnUrlServiceInterface::class);

        $priceCalculator = $this->createStub(PriceCalculatorInterface::class);
        $priceCalculator->method('getReceipt')
            ->willReturn(new WizardReceipt(lines: [], totalInCents: 500));

        $repo = $this->createMock(WizardSubmissionRepositoryInterface::class);

        $submission = $this->createMock(WizardSubmissionInterface::class);

        $factory = $this->createStub(WizardSubmissionFactoryInterface::class);
        $factory->method('createNew')->willReturn($submission);

        $bus = $this->createStub(EventDispatcherInterface::class);

        $wizard = $this->createStub(WizardFormInterface::class);
        $wizard->method('getUuid')->willReturn('w-2');
        $paymentSettings = InMemoryFormPaymentSettings::with($wizard, new PaymentSettings(PaymentMode::Required, 'mollie'));

        $data = new WizardFlowData();
        $data->steps = [
            'step-1' => [
                'email' => 'customer@example.com',
            ],
        ];

        $submission->expects(self::once())->method('setTotalAmountCents')->with(500);
        $submission->method('getTotalAmountCents')->willReturn(500);
        $submission->expects(self::once())->method('setStatus')->with(SubmissionStatus::AwaitingPayment);

        $repo->expects(self::once())->method('save')->with($submission);

        $creator = new WizardSubmissionCreator(
            requestStack: $requestStack,
            returnUrlService: $returnUrlService,
            priceCalculator: $priceCalculator,
            submissions: $repo,
            factory: $factory,
            eventDispatcher: $bus,
            conditionEvaluator: $this->createConfiguredStub(\Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionEvaluatorInterface::class, [
                'visibleFields' => new \Yiggle\FormWizardBundle\Form\Domain\Condition\VisibilityMap([
                    'step-1' => [
                        'email' => true,
                    ],
                ]),
            ]),
            completionGate: $this->paymentCompletionGate($this->createStub(WizardPaymentInitiatorInterface::class), $paymentSettings),
        );

        $result = $creator->create($wizard, $data, 'EUR');

        self::assertSame($submission, $result['submission']);
        self::assertTrue($result['held']);
    }
}
