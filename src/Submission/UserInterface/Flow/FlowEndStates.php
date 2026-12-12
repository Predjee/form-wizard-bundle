<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Flow;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Completion\AfterSendingPageInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionService;
use Yiggle\Hive\Submission\Application\Completion\CompletionStateInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionStatus;
use Yiggle\Hive\Submission\Application\Completion\HeldResultType;

/**
 * The pages that replace the steps of a form: the result of a held submission, the success page or the page after
 * sending right after finishing, and the reason the form takes no answers now.
 *
 * @internal
 */
final readonly class FlowEndStates
{
    private const string SOLD_OUT = 'sold_out';

    public function __construct(
        private CompletionService $completion,
        private CompletionStateInterface $completionState,
        private ?AfterSendingPageInterface $afterSending = null,
    ) {
    }

    /**
     * @param bool $preview an editor's preview has no held submission and is never unavailable
     *
     * @return SubmissionFlowResult|null null when the steps show
     */
    public function replacingSteps(Request $request, FormInterface $hiveForm, bool $preview): ?SubmissionFlowResult
    {
        $held = $preview ? null : $this->held($request, $hiveForm);
        if ($held !== null) {
            return $held;
        }

        $id = $hiveForm->getUuid();
        if ($this->completionState->consume($id)) {
            return $this->sentAway($request, $hiveForm)
                ?? SubmissionFlowResult::completed($hiveForm, $this->completionState->getSummary($id));
        }

        $unavailable = $preview ? null : $this->completion->unavailability($hiveForm);

        return $unavailable === null ? null : SubmissionFlowResult::unavailable($hiveForm, $unavailable);
    }

    /**
     * Result page of a submission held by the completion gate, for example while a payment is open; null when none
     * is held.
     */
    public function held(Request $request, FormInterface $hiveForm): ?SubmissionFlowResult
    {
        $isPost = $request->isMethod('POST');
        $held = $this->completion->heldResult(
            $hiveForm,
            refresh: $isPost,
            retryToken: $isPost && $request->request->has('hive_retry') ? $request->request->getString('_token') : null,
        );

        return match ($held?->type) {
            null => null,
            HeldResultType::NotFound => SubmissionFlowResult::notFound(),
            HeldResultType::Forbidden => SubmissionFlowResult::response(new Response('', Response::HTTP_FORBIDDEN)),
            HeldResultType::Redirect => SubmissionFlowResult::redirectOutOfFrame($request, $hiveForm, (string) $held->redirectUrl),
            HeldResultType::SoldOut => SubmissionFlowResult::unavailable($hiveForm, self::SOLD_OUT, Response::HTTP_CONFLICT),
            HeldResultType::Show => ($held->status === CompletionStatus::Completed ? $this->sentAway($request, $hiveForm) : null)
                ?? SubmissionFlowResult::completed($hiveForm, $held->summary, $held->status, $held->retryToken),
        };
    }

    /**
     * Sends a visitor who finished the form on to its chosen page, null when it has none. The form forgets the
     * result, so a later visit shows the form again instead of sending them away once more.
     */
    private function sentAway(Request $request, FormInterface $hiveForm): ?SubmissionFlowResult
    {
        $url = $this->afterSending?->urlOf($hiveForm);
        if ($url === null) {
            return null;
        }
        $this->completionState->clear($hiveForm->getUuid());

        return SubmissionFlowResult::redirectOutOfFrame($request, $hiveForm, $url);
    }
}
