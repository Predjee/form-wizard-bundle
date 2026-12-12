<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Flow;

use Symfony\Component\HttpFoundation\Request;
use Yiggle\Hive\Form\Application\Pricing\FormPaymentProfileInterface;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;

/**
 * Runs a website form for one request: shows what replaces its steps, or the current step, or finishes it.
 *
 * @internal
 */
final readonly class SubmissionFlow
{
    public function __construct(
        private FormRepositoryInterface $forms,
        private FlowReturnUrl $returnUrl,
        private FlowPrefill $prefill,
        private FlowEndStates $endStates,
        private FlowPages $pages,
        private FlowGate $gate,
        private FlowFinisher $finisher,
        private FormPaymentProfileInterface $payments,
    ) {
    }

    /**
     * @param string|null $currency overrides the form's currency
     * @param bool $preview an editor's preview: also unpublished or closed forms, and finishing stores and sends nothing
     */
    public function run(Request $request, string $id, ?string $currency = null, bool $preview = false): SubmissionFlowResult
    {
        $hiveForm = $this->forms->findByUuid($id);
        if (! $hiveForm || (! $preview && ! $hiveForm->isPublished())) {
            return SubmissionFlowResult::notFound();
        }

        if (! $preview) {
            $this->returnUrl->remember($request, $id);
        }
        $this->prefill->capture($request, $hiveForm);

        $instead = $this->endStates->replacingSteps($request, $hiveForm, $preview);
        if ($instead !== null) {
            return $instead;
        }

        $flow = $this->pages->open($hiveForm);
        $limited = $this->gate->refusesPost($request, $flow, $hiveForm, $preview);
        if ($limited !== null) {
            return $limited;
        }

        $submittedStep = $flow->getCursor()->getCurrentStep();
        $flow->handleRequest($request);
        $receipt = $this->pages->receiptOf($flow, $hiveForm);

        if (! $this->pages->isFinished($flow, $hiveForm, $submittedStep)) {
            return $this->pages->current($hiveForm, $flow, $receipt);
        }

        return $preview
            ? $this->finisher->finishPreview($request, $flow, $hiveForm, $receipt)
            : $this->finisher->finish($request, $flow, $hiveForm, $receipt, $currency ?? $this->payments->currency($hiveForm));
    }
}
