<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Flow;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\Hive\Submission\Application\FieldValue\DateAnswer;
use Yiggle\Hive\Submission\Application\Receipt\NoStoredReceipts;
use Yiggle\Hive\Submission\Application\Receipt\StoredReceiptsInterface;
use Yiggle\Hive\Submission\Application\Search\AnswerSearchText;
use Yiggle\Hive\Submission\Application\Search\ChoiceAnswers;
use Yiggle\Hive\Submission\Domain\Event\SubmissionCreatedEvent;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\FormDefinitionRecordsInterface;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;
use Yiggle\Hive\Upload\Application\Storage\UploadFinalizer;

/**
 * @internal This service orchestrates creation of submissions and is considered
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
        private EventDispatcherInterface $eventDispatcher,
        private ConditionEvaluatorInterface $conditionEvaluator,
        private CompletionGateInterface $completionGate,
        private AnswerSearchText $searchText,
        private ChoiceAnswers $choices,
        private ?UploadFinalizer $uploads = null,
        private ?CapacityService $capacity = null,
        #[AutowireIterator(SubmittedDataProcessorInterface::TAG)]
        private iterable $dataProcessors = [],
        private StoredReceiptsInterface $receipts = new NoStoredReceipts(),
        private ?SubmissionReservations $reservations = null,
        private ?FormDefinitionRecordsInterface $definitions = null,
    ) {
    }

    /**
     * @return array{submission: SubmissionInterface, held: bool}
     */
    public function create(FormInterface $form, SubmissionFlowData $data, string $currency, ?string $returnUrl = null): array
    {
        $visibleData = $this->conditionEvaluator->visibleFields($form, $data->steps)->filter($data->steps);
        $submittedData = $visibleData;
        foreach ($this->dataProcessors as $processor) {
            $submittedData = $processor->process($form, $submittedData);
        }

        $submission = new Submission(Form::of($form));
        if ($this->definitions !== null) {
            $submission->answeredAgainst($this->definitions->current($form));
        }
        $answers = DateAnswer::storable($this->uploads?->finalize($form, $submittedData, $submission->getUuid()) ?? $submittedData);
        $submission->recordAnswers($answers, $this->searchText->of($submission->getDefinition(), $answers), $this->choices->keysOf($submission->getDefinition(), $answers));
        $receipt = $this->priceCalculator->getReceipt($form, $submittedData);
        $submission->price($receipt->getTotalMinor(), $currency);
        $submission->returnTo($returnUrl);

        // A held submission keeps its place from the start; the gate starts what it waits for once it is stored.
        $held = $this->completionGate->holds($form, $submission);
        $held ? $submission->awaitPayment() : $submission->complete();

        $save = function () use ($form, $submission, $receipt, $submittedData): void {
            $this->receipts->store($submission, $receipt);
            $this->submissions->save($submission);
            $this->reservations?->place($form, $submission, $submittedData);
        };
        if ($this->capacity !== null) {
            $this->capacity->guard($form, $submittedData, $save);
        } else {
            $save();
        }
        $this->eventDispatcher->dispatch(new SubmissionCreatedEvent($form, $submission, $submittedData));

        return [
            'submission' => $submission,
            'held' => $held,
        ];
    }
}
