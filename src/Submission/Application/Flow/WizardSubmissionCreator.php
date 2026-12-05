<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Flow;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Availability\SubmissionReservations;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityService;
use Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\FormWizardBundle\Submission\Application\Receipt\NoStoredReceipts;
use Yiggle\FormWizardBundle\Submission\Application\Receipt\StoredReceiptsInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Event\WizardSubmissionCreatedEvent;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionFactoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Upload\Application\Storage\UploadFinalizer;

/**
 * @internal This service orchestrates creation of wizard submissions and is considered
 *           an internal implementation detail of the bundle.
 */
final readonly class WizardSubmissionCreator implements WizardSubmissionCreatorInterface
{
    /**
     * @param iterable<SubmittedDataProcessorInterface> $dataProcessors
     */
    public function __construct(
        private PriceCalculatorInterface $priceCalculator,
        private WizardSubmissionRepositoryInterface $submissions,
        private WizardSubmissionFactoryInterface $factory,
        private EventDispatcherInterface $eventDispatcher,
        private ConditionEvaluatorInterface $conditionEvaluator,
        private CompletionGateInterface $completionGate,
        private ?UploadFinalizer $uploads = null,
        private ?CapacityService $capacity = null,
        #[AutowireIterator(SubmittedDataProcessorInterface::TAG)]
        private iterable $dataProcessors = [],
        private StoredReceiptsInterface $receipts = new NoStoredReceipts(),
        private ?SubmissionReservations $reservations = null,
    ) {
    }

    /**
     * @return array{submission: WizardSubmissionInterface, held: bool}
     */
    public function create(WizardFormInterface $wizard, WizardFlowData $data, string $currency, ?string $returnUrl = null): array
    {
        $visibleData = $this->conditionEvaluator->visibleFields($wizard, $data->steps)->filter($data->steps);
        $submittedData = $visibleData;
        foreach ($this->dataProcessors as $processor) {
            $submittedData = $processor->process($wizard, $submittedData);
        }

        $submission = $this->factory->createNew();

        $submission->setForm($wizard);
        $submission->setData($this->uploads?->finalize($wizard, $submittedData, $submission->getUuid()) ?? $submittedData);
        $receipt = $this->priceCalculator->getReceipt($wizard, $submittedData);
        $submission->setTotalAmountCents($receipt->getTotalCents());
        $submission->setCurrency($currency);

        if ($returnUrl !== null && $returnUrl !== '') {
            $submission->setReturnUrl($returnUrl);
        }

        // A held submission keeps its place from the start; the gate starts what it waits for once it is stored.
        $held = $this->completionGate->holds($wizard, $submission);
        $submission->setStatus($held ? SubmissionStatus::AwaitingPayment : SubmissionStatus::Completed);

        $save = function () use ($wizard, $submission, $receipt, $submittedData): void {
            $this->receipts->store($submission, $receipt);
            $this->submissions->save($submission);
            $this->reservations?->place($wizard, $submission, $submittedData);
        };
        if ($this->capacity !== null) {
            $this->capacity->guard($wizard, $submittedData, $save);
        } else {
            $save();
        }
        $this->eventDispatcher->dispatch(new WizardSubmissionCreatedEvent($wizard, $submission, $submittedData));

        return [
            'submission' => $submission,
            'held' => $held,
        ];
    }
}
