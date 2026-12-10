<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Flow;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\Hive\Submission\Application\FieldValue\DateAnswer;
use Yiggle\Hive\Submission\Application\Receipt\NoStoredReceipts;
use Yiggle\Hive\Submission\Application\Receipt\StoredReceiptsInterface;
use Yiggle\Hive\Submission\Domain\Event\SubmissionCreatedEvent;
use Yiggle\Hive\Submission\Domain\Model\SubmissionFactoryInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;
use Yiggle\Hive\Upload\Application\Storage\UploadFinalizer;

/**
 * @internal This service orchestrates creation of wizard submissions and is considered
 *           an internal implementation detail of the bundle.
 */
final readonly class SubmissionCreator implements SubmissionCreatorInterface
{
    /**
     * @param iterable<SubmittedDataProcessorInterface> $dataProcessors
     */
    public function __construct(
        private PriceCalculatorInterface $priceCalculator,
        private SubmissionRepositoryInterface $submissions,
        private SubmissionFactoryInterface $factory,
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
     * @return array{submission: SubmissionInterface, held: bool}
     */
    public function create(FormInterface $wizard, SubmissionFlowData $data, string $currency, ?string $returnUrl = null): array
    {
        $visibleData = $this->conditionEvaluator->visibleFields($wizard, $data->steps)->filter($data->steps);
        $submittedData = $visibleData;
        foreach ($this->dataProcessors as $processor) {
            $submittedData = $processor->process($wizard, $submittedData);
        }

        $submission = $this->factory->createNew();

        $submission->setForm($wizard);
        $submission->setData(DateAnswer::storable($this->uploads?->finalize($wizard, $submittedData, $submission->getUuid()) ?? $submittedData));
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
        $this->eventDispatcher->dispatch(new SubmissionCreatedEvent($wizard, $submission, $submittedData));

        return [
            'submission' => $submission,
            'held' => $held,
        ];
    }
}
