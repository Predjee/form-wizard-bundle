<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Flow;

use Symfony\Component\Form\Flow\FormFlowInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionService;

/**
 * Turns the submit gate's refusals into pages: too many posts on any step, and a failed captcha, spam or rate
 * limit when a finished form is sent.
 *
 * @internal
 */
final readonly class FlowGate
{
    public function __construct(
        private SubmitGate $gate,
        private CompletionService $completion,
        private FlowPrefill $prefill,
        private FlowReturnUrl $returnUrl,
        private FlowPages $pages,
    ) {
    }

    /**
     * @param FormFlowInterface<mixed> $flow
     * @param bool                     $preview an editor's preview is never limited
     */
    public function refusesPost(Request $request, FormFlowInterface $flow, FormInterface $hiveForm, bool $preview): ?SubmissionFlowResult
    {
        return $preview || $this->gate->admits($request, $hiveForm->getUuid()) ? null : $this->pages->rateLimited($hiveForm, $flow);
    }

    /**
     * The page when the gate refuses a finished form, null when it lets it through. Spam looks finished to the bot,
     * so it learns nothing.
     *
     * @param FormFlowInterface<mixed> $flow
     */
    public function refusesFinish(Request $request, FormFlowInterface $flow, FormInterface $hiveForm, ReceiptInterface $receipt): ?SubmissionFlowResult
    {
        switch ($this->gate->verdict($request, $hiveForm)) {
            case SubmitVerdict::CaptchaFailed:
                return $this->pages->refused($hiveForm, $flow, $receipt, 'yiggle_hive.submission.validation.captcha', Response::HTTP_UNPROCESSABLE_ENTITY, fallback: 'Please confirm that you are not a robot.');
            case SubmitVerdict::Spam:
                $flow->getConfig()->getDataStorage()->clear();
                $this->prefill->forget($request, $hiveForm);
                $this->completion->discard($hiveForm);

                return SubmissionFlowResult::redirect($this->returnUrl->afterFinishing($request, $hiveForm->getUuid()));
            case SubmitVerdict::RateLimited:
                return $this->pages->rateLimited($hiveForm, $flow);
            case SubmitVerdict::Accepted:
                return null;
        }
    }
}
