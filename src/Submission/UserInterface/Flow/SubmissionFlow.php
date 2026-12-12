<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Flow;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Form\Flow\ButtonFlowInterface;
use Symfony\Component\Form\Flow\FormFlowInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Pricing\FormPaymentProfileInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Submission\Application\Completion\AfterSendingPageInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionOutcome;
use Yiggle\Hive\Submission\Application\Completion\CompletionOutcomeType;
use Yiggle\Hive\Submission\Application\Completion\CompletionService;
use Yiggle\Hive\Submission\Application\Completion\CompletionStateInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionStatus;
use Yiggle\Hive\Submission\Application\Completion\HeldResultType;
use Yiggle\Hive\Submission\Application\Flow\SubmissionFlowData;
use Yiggle\Hive\Submission\Application\Receipt\ReceiptResolver;
use Yiggle\Hive\Submission\UserInterface\Form\Flow\SubmissionFlowType;

/**
 * Drives the Symfony Form Flow of a website form. Decisions are taken by {@see CompletionService};
 * this class translates its outcomes into responses.
 *
 * @internal
 */
final readonly class SubmissionFlow
{
    private const string SOLD_OUT = 'sold_out';

    public function __construct(
        private FormFactoryInterface $formFactory,
        private FormRepositoryInterface $formRepository,
        private ReceiptResolver $receiptResolver,
        private CompletionService $completion,
        private CompletionStateInterface $completionState,
        private FlowReturnUrl $returnUrl,
        private ConditionEvaluatorInterface $conditionEvaluator,
        private FlowPrefill $prefill,
        private FormPaymentProfileInterface $payments,
        private SubmitGate $gate,
        private ?AfterSendingPageInterface $afterSending = null,
        private ?TranslatorInterface $translator = null,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @param string|null $currency overrides the form's currency
     * @param bool $preview an editor's preview: also unpublished or closed forms, and finishing stores and sends nothing
     */
    public function run(Request $request, string $id, ?string $currency = null, bool $preview = false): SubmissionFlowResult
    {
        $hiveForm = $this->formRepository->findByUuid($id);
        if (! $hiveForm || (! $preview && ! $hiveForm->isPublished())) {
            return SubmissionFlowResult::notFound();
        }

        if (! $preview) {
            $this->returnUrl->remember($request, $id);
        }
        $this->prefill->capture($request, $hiveForm);

        $before = $this->beforeTheFlow($request, $hiveForm, $preview);
        if ($before !== null) {
            return $before;
        }

        $flow = $this->formFactory->create(SubmissionFlowType::class, [], [
            'hive_form' => $hiveForm,
        ]);
        $flow instanceof FormFlowInterface || throw new \LogicException(\sprintf('%s builds a form flow.', SubmissionFlowType::class));
        if (! $preview && ! $this->gate->admits($request, $id)) {
            return $this->rateLimited($flow, $hiveForm);
        }

        $submittedStep = $flow->getCursor()->getCurrentStep();
        $flow->handleRequest($request);
        $receipt = $this->receiptResolver->fromFlow($flow, $hiveForm);

        if ($flow->isSubmitted() && $flow->isValid() && ($flow->isFinished() || $this->movedPastLastVisibleStep($flow, $hiveForm, $submittedStep))) {
            return $preview
                ? $this->finishPreview($request, $flow, $hiveForm, $receipt)
                : $this->finish($request, $flow, $hiveForm, $receipt, $currency ?? $this->payments->currency($hiveForm));
        }

        $status = ($flow->getStepForm()->isSubmitted() && ! $flow->getStepForm()->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->page($hiveForm, $flow->getStepForm()->createView(), $receipt, $status);
    }

    /**
     * A page that replaces the steps: the result of a held submission, the success page right after finishing, or
     * the reason the form takes no answers now.
     */
    private function beforeTheFlow(Request $request, FormInterface $hiveForm, bool $preview): ?SubmissionFlowResult
    {
        $held = $preview ? null : $this->heldResult($request, $hiveForm);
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
     * Completes a finished form once the submit gate lets it through, and turns the outcome into a response.
     *
     * @param FormFlowInterface<mixed> $flow
     */
    private function finish(Request $request, FormFlowInterface $flow, FormInterface $hiveForm, ReceiptInterface $receipt, string $currency): SubmissionFlowResult
    {
        $refused = $this->refusedByGate($request, $flow, $hiveForm, $receipt);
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

        if ($outcome->type === CompletionOutcomeType::OptionFull || $outcome->type === CompletionOutcomeType::Rejected) {
            [$message, $parameters] = $this->refusalMessage($hiveForm, $outcome);
            $this->logger->notice('Yiggle Hive: submission refused.', [
                'form' => $id,
                'reason' => $message,
            ]);
            $flow->addError(new FormError($this->translator?->trans($message, $parameters, 'yiggle_hive') ?? $message));

            return $this->page($hiveForm, $flow->createView(), $receipt, Response::HTTP_CONFLICT);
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
            CompletionOutcomeType::Held => $this->heldResult($request, $hiveForm) ?? SubmissionFlowResult::notFound(),
            CompletionOutcomeType::Redirect => SubmissionFlowResult::redirectOutOfFrame($request, $hiveForm, (string) $outcome->redirectUrl),
            default => SubmissionFlowResult::redirect($this->returnUrl->afterFinishing($request, $id)),
        };
    }

    /**
     * The response when the submit gate refuses a finished form, null when it lets it through. Spam looks finished
     * to the bot, so it learns nothing.
     *
     * @param FormFlowInterface<mixed> $flow
     */
    private function refusedByGate(Request $request, FormFlowInterface $flow, FormInterface $hiveForm, ReceiptInterface $receipt): ?SubmissionFlowResult
    {
        switch ($this->gate->verdict($request, $hiveForm)) {
            case SubmitVerdict::CaptchaFailed:
                $flow->addError(new FormError($this->translator?->trans('yiggle_hive.submission.validation.captcha', [], 'yiggle_hive') ?? 'Please confirm that you are not a robot.'));

                return $this->page($hiveForm, $flow->createView(), $receipt, Response::HTTP_UNPROCESSABLE_ENTITY);
            case SubmitVerdict::Spam:
                $flow->getConfig()->getDataStorage()->clear();
                $this->prefill->forget($request, $hiveForm);
                $this->completion->discard($hiveForm);

                return SubmissionFlowResult::redirect($this->returnUrl->afterFinishing($request, $hiveForm->getUuid()));
            case SubmitVerdict::RateLimited:
                return $this->rateLimited($flow, $hiveForm);
            case SubmitVerdict::Accepted:
                return null;
        }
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

    /**
     * Shows the normal success page without creating a submission, so no mail, payment or webhook follows.
     *
     * @param FormFlowInterface<mixed> $flow
     */
    private function finishPreview(Request $request, FormFlowInterface $flow, FormInterface $hiveForm, ReceiptInterface $receipt): SubmissionFlowResult
    {
        $data = $this->answers($flow);
        $flow->getConfig()->getDataStorage()->clear();
        $this->prefill->forget($request, $hiveForm);
        $this->completion->completePreview($hiveForm, $data, $receipt);

        return SubmissionFlowResult::redirect($request->getSchemeAndHttpHost() . $request->getPathInfo());
    }

    /**
     * The steps of the form with the given form view; the receipt shows once it has lines.
     */
    private function page(FormInterface $hiveForm, FormView $form, ReceiptInterface $receipt, int $status = Response::HTTP_OK): SubmissionFlowResult
    {
        return SubmissionFlowResult::steps($hiveForm, $form, $receipt, \count($receipt->getLines()) > 0, $status);
    }

    /**
     * @param FormFlowInterface<mixed> $flow
     */
    private function rateLimited(FormFlowInterface $flow, FormInterface $hiveForm): SubmissionFlowResult
    {
        $flow->addError(new FormError($this->translator?->trans('yiggle_hive.submission.validation.rate_limited', [], 'yiggle_hive') ?? 'Too many submissions, please try again later.'));

        return SubmissionFlowResult::steps($hiveForm, $flow->createView(), $this->receiptResolver->fromFlow($flow, $hiveForm), false, Response::HTTP_TOO_MANY_REQUESTS);
    }

    /**
     * Result page of a submission held by the completion gate, for example while a payment is open.
     */
    private function heldResult(Request $request, FormInterface $hiveForm): ?SubmissionFlowResult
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

    /**
     * The translation key and parameters of a refused submission. A full option names its step, so the visitor
     * knows where to choose another one.
     *
     * @return array{string, array<string, string>}
     */
    private function refusalMessage(FormInterface $hiveForm, CompletionOutcome $outcome): array
    {
        if ($outcome->rejectionMessage !== null) {
            return [$outcome->rejectionMessage, []];
        }
        foreach ($hiveForm->getSteps() as $step) {
            if ($outcome->stepUuid !== null && $step->getUuid() === $outcome->stepUuid && $step->getTitle() !== '') {
                return ['yiggle_hive.submission.capacity.option_full_on_step', [
                    '%step%' => $step->getTitle(),
                ]];
            }
        }

        return ['yiggle_hive.submission.capacity.option_full', []];
    }

    /**
     * Symfony's flow resets itself when "Next" only finds skipped steps, but does not report that as finished.
     *
     * @param FormFlowInterface<mixed> $flow
     */
    private function movedPastLastVisibleStep(FormFlowInterface $flow, FormInterface $hiveForm, string $submittedStep): bool
    {
        $button = $flow->getClickedButton();
        if (! $button instanceof ButtonFlowInterface || $button->getName() !== 'next') {
            return false;
        }

        $data = $flow->getData();
        $visibility = $this->conditionEvaluator->visibleFields($hiveForm, SubmissionFlowData::fromArray(\is_array($data) ? $data : [])->steps);
        $steps = $flow->getCursor()->getSteps();
        $later = \array_slice($steps, (int) array_search($submittedStep, $steps, true) + 1);

        return $later !== [] && array_all($later, static fn (string $step): bool => ! $visibility->isStepVisible($step));
    }
}
