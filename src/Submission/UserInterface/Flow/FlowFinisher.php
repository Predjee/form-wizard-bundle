<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Flow;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Form\Flow\FormFlowInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionOutcomeType;
use Yiggle\Hive\Submission\Application\Completion\CompletionService;
use Yiggle\Hive\Submission\Application\Flow\SubmissionFlowData;

/**
 * Finishes a form the visitor sent: completes it once the submit gate lets it through and turns the outcome into a
 * page, or, in an editor's preview, shows the success page without storing anything.
 *
 * @internal
 */
final readonly class FlowFinisher
{
    public function __construct(
        private CompletionService $completion,
        private FlowGate $gate,
        private FlowEndStates $endStates,
        private FlowPrefill $prefill,
        private FlowReturnUrl $returnUrl,
        private FlowPages $pages,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @param FormFlowInterface<mixed> $flow
     */
    public function finish(Request $request, FormFlowInterface $flow, FormInterface $hiveForm, ReceiptInterface $receipt, string $currency): SubmissionFlowResult
    {
        $refused = $this->gate->refusesFinish($request, $flow, $hiveForm, $receipt);
        if ($refused !== null) {
            return $refused;
        }

        $id = $hiveForm->getUuid();
        $outcome = $this->completion->complete(
            form: $hiveForm,
            data: $this->answers($flow),
            currency: $currency,
            returnUrl: $this->returnUrl->of($request, $id),
            summary: $receipt,
        );

        if ($outcome->isRefusal()) {
            [$message, $parameters] = $outcome->refusalMessage($hiveForm);
            $this->logger->notice('Yiggle Hive: submission refused.', [
                'form' => $id,
                'reason' => $message,
            ]);

            return $this->pages->refused($hiveForm, $flow, $receipt, $message, Response::HTTP_CONFLICT, $parameters);
        }

        $flow->getConfig()->getDataStorage()->clear();

        if ($outcome->type === CompletionOutcomeType::Unavailable) {
            $this->logger->notice('Yiggle Hive: submission refused, no places left.', [
                'form' => $id,
                'reason' => $outcome->unavailableReason,
            ]);

            return SubmissionFlowResult::unavailable($hiveForm, (string) $outcome->unavailableReason, Response::HTTP_CONFLICT);
        }

        $this->prefill->forget($request, $hiveForm);

        return match ($outcome->type) {
            CompletionOutcomeType::Held => $this->endStates->held($request, $hiveForm) ?? SubmissionFlowResult::notFound(),
            CompletionOutcomeType::Redirect => SubmissionFlowResult::redirectOutOfFrame($request, $hiveForm, (string) $outcome->redirectUrl),
            default => SubmissionFlowResult::redirect($this->returnUrl->afterFinishing($request, $id)),
        };
    }

    /**
     * Shows the normal success page without creating a submission, so no mail, payment or webhook follows.
     *
     * @param FormFlowInterface<mixed> $flow
     */
    public function finishPreview(Request $request, FormFlowInterface $flow, FormInterface $hiveForm, ReceiptInterface $receipt): SubmissionFlowResult
    {
        $data = $this->answers($flow);
        $flow->getConfig()->getDataStorage()->clear();
        $this->prefill->forget($request, $hiveForm);
        $this->completion->completePreview($hiveForm, $data, $receipt);

        return SubmissionFlowResult::redirect($request->getSchemeAndHttpHost() . $request->getPathInfo());
    }

    /**
     * The storage only holds steps saved by an earlier move, so the answers of the step that was just submitted live
     * in the flow data. Finishing through skipped steps leaves stale storage behind.
     *
     * @param FormFlowInterface<mixed> $flow
     */
    private function answers(FormFlowInterface $flow): SubmissionFlowData
    {
        $stored = $flow->getConfig()->getDataStorage()->load();
        $current = $flow->getData();

        return SubmissionFlowData::fromArray(array_replace(\is_array($stored) ? $stored : [], \is_array($current) ? $current : []));
    }
}
