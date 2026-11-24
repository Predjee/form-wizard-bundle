<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\FormWizardBundle\Application\Contract\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Application\Data\WizardFlowData;
use Yiggle\FormWizardBundle\Application\Event\WizardSubmissionCreatedEvent;
use Yiggle\FormWizardBundle\Application\Security\ReturnUrlServiceInterface;
use Yiggle\FormWizardBundle\Application\Service\WizardSubmissionCreator;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentCompletionGate;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\WizardPaymentInitiatorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Domain\Contract\Factory\WizardSubmissionFactoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Model\WizardReceipt;
use Yiggle\FormWizardBundle\Domain\Submission\SubmissionStatus;

final class WizardSubmissionCreatorTest extends TestCase
{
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
        $wizard->method('getPaymentSettings')->willReturn(new PaymentSettings()
            ->withPaymentMode(PaymentMode::None)
            ->withPaymentProvider(null));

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
            conditionEvaluator: $this->createConfiguredStub(\Yiggle\FormWizardBundle\Domain\Contract\ConditionEvaluatorInterface::class, [
                'visibleFields' => new \Yiggle\FormWizardBundle\Domain\Model\Condition\VisibilityMap([
                    'step-1' => [
                        'email' => true,
                    ],
                ]),
            ]),
            completionGate: new PaymentCompletionGate($this->createStub(WizardPaymentInitiatorInterface::class)),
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
        $wizard->method('getPaymentSettings')->willReturn(new PaymentSettings()
            ->withPaymentMode(PaymentMode::Required)
            ->withPaymentProvider('mollie'));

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
            conditionEvaluator: $this->createConfiguredStub(\Yiggle\FormWizardBundle\Domain\Contract\ConditionEvaluatorInterface::class, [
                'visibleFields' => new \Yiggle\FormWizardBundle\Domain\Model\Condition\VisibilityMap([
                    'step-1' => [
                        'email' => true,
                    ],
                ]),
            ]),
            completionGate: new PaymentCompletionGate($this->createStub(WizardPaymentInitiatorInterface::class)),
        );

        $result = $creator->create($wizard, $data, 'EUR');

        self::assertSame($submission, $result['submission']);
        self::assertTrue($result['held']);
    }
}
