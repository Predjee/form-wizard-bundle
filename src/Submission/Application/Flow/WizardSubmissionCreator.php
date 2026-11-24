<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Flow;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\FormWizardBundle\Application\Upload\UploadFinalizer;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityService;
use Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\FormWizardBundle\Submission\Application\Event\WizardSubmissionCreatedEvent;
use Yiggle\FormWizardBundle\Submission\Application\Security\ReturnUrlServiceInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionFactoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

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
        private RequestStack $requestStack,
        private ReturnUrlServiceInterface $returnUrlService,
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
    ) {
    }

    /**
     * @return array{submission: WizardSubmissionInterface, held: bool}
     */
    public function create(WizardFormInterface $wizard, WizardFlowData $data, string $currency): array
    {
        $visibleData = $this->conditionEvaluator->visibleFields($wizard, $data->steps)->filter($data->steps);
        $submittedData = $visibleData;
        foreach ($this->dataProcessors as $processor) {
            $submittedData = $processor->process($wizard, $submittedData);
        }
        $request = $this->requestStack->getCurrentRequest();

        $submission = $this->factory->createNew();

        $submission->setForm($wizard);
        $submission->setData($this->uploads?->finalize($wizard, $submittedData, $submission->getUuid()) ?? $submittedData);
        $submission->setTotalAmountCents($this->priceCalculator->getReceipt($wizard, $submittedData)->getTotalCents());
        $submission->setCurrency($currency);

        if ($request instanceof Request) {
            $returnTo = $this->resolveReturnTo($request, $wizard->getUuid());
            if ($returnTo) {
                $submission->setReturnUrl($returnTo);
            }
        }

        // A held submission keeps its place from the start; the gate starts what it waits for once it is stored.
        $held = $this->completionGate->holds($wizard, $submission);
        $submission->setStatus($held ? SubmissionStatus::AwaitingPayment : SubmissionStatus::Completed);

        $save = fn () => $this->submissions->save($submission);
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

    private function resolveReturnTo(Request $request, string $wizardUuid): ?string
    {
        try {
            $fromSession = $request->getSession()->get('fw_return_to_' . $wizardUuid);
            if (\is_string($fromSession)) {
                $fromSession = $this->returnUrlService->normalize($fromSession);
                if (
                    $fromSession !== null
                    && (str_starts_with($fromSession, '/') || $this->returnUrlService->isSameHostAbsoluteUrl($fromSession, $request))
                ) {
                    return $fromSession;
                }
            }
        } catch (\Throwable) {
        }

        return $this->returnUrlService->resolveReturnTo($request);
    }
}
