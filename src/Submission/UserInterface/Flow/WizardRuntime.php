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
use Yiggle\Hive\Form\Application\Commerce\CommerceFeature;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\Hive\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionOutcome;
use Yiggle\Hive\Submission\Application\Completion\CompletionOutcomeType;
use Yiggle\Hive\Submission\Application\Completion\HeldResultType;
use Yiggle\Hive\Submission\Application\Completion\WizardCompletionService;
use Yiggle\Hive\Submission\Application\Completion\WizardCompletionStateInterface;
use Yiggle\Hive\Submission\Application\Flow\WizardFlowData;
use Yiggle\Hive\Submission\Application\Receipt\ReceiptResolver;
use Yiggle\Hive\Submission\UserInterface\Form\Flow\WizardFlowType;

/**
 * Drives the Symfony Form Flow of a website wizard. Decisions are taken by {@see WizardCompletionService};
 * this class translates its outcomes into responses.
 *
 * @internal
 */
final readonly class WizardRuntime
{
    private const string SOLD_OUT = 'sold_out';

    public function __construct(
        private FormFactoryInterface $formFactory,
        private WizardFormRepositoryInterface $wizardFormRepository,
        private ReceiptResolver $receiptResolver,
        private WizardCompletionService $completion,
        private WizardCompletionStateInterface $completionState,
        private WizardReturnUrl $returnUrl,
        private ConditionEvaluatorInterface $conditionEvaluator,
        private WizardPrefill $prefill,
        private CommerceFeature $commerce,
        private SubmitGate $gate,
        private ?TranslatorInterface $translator = null,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @param string|null $currency overrides the form's currency
     * @param bool $preview an editor's preview: also unpublished or closed forms, and finishing stores and sends nothing
     */
    public function run(Request $request, string $id, ?string $currency = null, bool $preview = false): WizardRuntimeResult
    {
        $wizard = $this->wizardFormRepository->findByUuid($id);
        if (! $wizard || (! $preview && ! $wizard->isPublished())) {
            return WizardRuntimeResult::notFound();
        }

        if (! $preview) {
            $this->returnUrl->remember($request, $id);
        }
        $this->prefill->capture($request, $wizard);

        $before = $this->beforeTheFlow($request, $wizard, $preview);
        if ($before !== null) {
            return $before;
        }

        /** @var FormFlowInterface<mixed> $flow */
        $flow = $this->formFactory->create(WizardFlowType::class, [], [
            'wizard' => $wizard,
        ]);
        if (! $preview && ! $this->gate->admits($request, $id)) {
            return $this->rateLimited($flow, $wizard);
        }

        $submittedStep = $flow->getCursor()->getCurrentStep();
        $flow->handleRequest($request);
        $receipt = $this->receiptResolver->fromFlow($flow, $wizard);

        if ($flow->isSubmitted() && $flow->isValid() && ($flow->isFinished() || $this->movedPastLastVisibleStep($flow, $wizard, $submittedStep))) {
            return $preview
                ? $this->finishPreview($request, $flow, $wizard, $receipt)
                : $this->finish($request, $flow, $wizard, $receipt, $currency ?? $this->commerce->currency($wizard));
        }

        $status = ($flow->getStepForm()->isSubmitted() && ! $flow->getStepForm()->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->page($wizard, $flow->getStepForm()->createView(), $receipt, $status);
    }

    /**
     * A page that replaces the steps: the result of a held submission, the success page right after finishing, or
     * the reason the form takes no answers now.
     */
    private function beforeTheFlow(Request $request, WizardFormInterface $wizard, bool $preview): ?WizardRuntimeResult
    {
        $held = $preview ? null : $this->heldResult($request, $wizard);
        if ($held !== null) {
            return $held;
        }

        $id = $wizard->getUuid();
        if ($this->completionState->consume($id)) {
            $summary = $this->completionState->getSummary($id);

            return WizardRuntimeResult::completed($wizard, $summary, $summary !== null && $wizard->getShowSummary());
        }

        $unavailable = $preview ? null : $this->completion->unavailability($wizard);

        return $unavailable === null ? null : WizardRuntimeResult::unavailable($wizard, $unavailable);
    }

    /**
     * Completes a finished wizard once the submit gate lets it through, and turns the outcome into a response.
     *
     * @param FormFlowInterface<mixed> $flow
     */
    private function finish(Request $request, FormFlowInterface $flow, WizardFormInterface $wizard, WizardReceiptInterface $receipt, string $currency): WizardRuntimeResult
    {
        $refused = $this->refusedByGate($request, $flow, $wizard, $receipt);
        if ($refused !== null) {
            return $refused;
        }

        $id = $wizard->getUuid();
        $outcome = $this->completion->complete(
            wizard: $wizard,
            data: $this->answers($flow),
            currency: $currency,
            returnUrl: $this->returnUrl->of($request, $id),
            summary: $receipt,
        );

        if ($outcome->type === CompletionOutcomeType::OptionFull || $outcome->type === CompletionOutcomeType::Rejected) {
            [$message, $parameters] = $this->refusalMessage($wizard, $outcome);
            $this->logger->notice('Form wizard: submission refused.', [
                'wizard' => $id,
                'reason' => $message,
            ]);
            $flow->addError(new FormError($this->translator?->trans($message, $parameters, 'yiggle_hive') ?? $message));

            return $this->page($wizard, $flow->createView(), $receipt, Response::HTTP_CONFLICT);
        }

        $flow->getConfig()->getDataStorage()->clear();

        if ($outcome->type === CompletionOutcomeType::Unavailable) {
            $this->logger->notice('Form wizard: submission refused, no places left.', [
                'wizard' => $id,
                'reason' => $outcome->unavailableReason,
            ]);

            return WizardRuntimeResult::unavailable($wizard, (string) $outcome->unavailableReason, Response::HTTP_CONFLICT);
        }

        $this->prefill->forget($request, $wizard);

        return match ($outcome->type) {
            CompletionOutcomeType::Held => $this->heldResult($request, $wizard) ?? WizardRuntimeResult::notFound(),
            CompletionOutcomeType::Redirect => WizardRuntimeResult::redirectOutOfFrame($request, (string) $outcome->redirectUrl),
            default => WizardRuntimeResult::redirect($this->returnUrl->afterFinishing($request, $id)),
        };
    }

    /**
     * The response when the submit gate refuses a finished wizard, null when it lets it through. Spam looks finished
     * to the bot, so it learns nothing.
     *
     * @param FormFlowInterface<mixed> $flow
     */
    private function refusedByGate(Request $request, FormFlowInterface $flow, WizardFormInterface $wizard, WizardReceiptInterface $receipt): ?WizardRuntimeResult
    {
        switch ($this->gate->verdict($request, $wizard)) {
            case SubmitVerdict::CaptchaFailed:
                $flow->addError(new FormError($this->translator?->trans('yiggle_hive.submission.validation.captcha', [], 'yiggle_hive') ?? 'Please confirm that you are not a robot.'));

                return $this->page($wizard, $flow->createView(), $receipt, Response::HTTP_UNPROCESSABLE_ENTITY);
            case SubmitVerdict::Spam:
                $flow->getConfig()->getDataStorage()->clear();
                $this->prefill->forget($request, $wizard);
                $this->completion->discard($wizard);

                return WizardRuntimeResult::redirect($this->returnUrl->afterFinishing($request, $wizard->getUuid()));
            case SubmitVerdict::RateLimited:
                return $this->rateLimited($flow, $wizard);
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
    private function answers(FormFlowInterface $flow): WizardFlowData
    {
        $stored = $flow->getConfig()->getDataStorage()->load();
        $current = $flow->getData();

        return WizardFlowData::fromArray(array_replace(\is_array($stored) ? $stored : [], \is_array($current) ? $current : []));
    }

    /**
     * Shows the normal success page without creating a submission, so no mail, payment or webhook follows.
     *
     * @param FormFlowInterface<mixed> $flow
     */
    private function finishPreview(Request $request, FormFlowInterface $flow, WizardFormInterface $wizard, WizardReceiptInterface $receipt): WizardRuntimeResult
    {
        $flow->getConfig()->getDataStorage()->clear();
        $this->prefill->forget($request, $wizard);
        $this->completionState->markCompleted($wizard->getUuid(), $receipt);

        return WizardRuntimeResult::redirect($request->getSchemeAndHttpHost() . $request->getPathInfo());
    }

    /**
     * The steps of the wizard with the given form view; the receipt shows once it has lines.
     */
    private function page(WizardFormInterface $wizard, FormView $form, WizardReceiptInterface $receipt, int $status = Response::HTTP_OK): WizardRuntimeResult
    {
        return WizardRuntimeResult::steps($wizard, $form, $receipt, \count($receipt->getLines()) > 0, $status);
    }

    /**
     * @param FormFlowInterface<mixed> $flow
     */
    private function rateLimited(FormFlowInterface $flow, WizardFormInterface $wizard): WizardRuntimeResult
    {
        $flow->addError(new FormError($this->translator?->trans('yiggle_hive.submission.validation.rate_limited', [], 'yiggle_hive') ?? 'Too many submissions, please try again later.'));

        return WizardRuntimeResult::steps($wizard, $flow->createView(), $this->receiptResolver->fromFlow($flow, $wizard), false, Response::HTTP_TOO_MANY_REQUESTS);
    }

    /**
     * Result page of a submission held by the completion gate, for example while a payment is open.
     */
    private function heldResult(Request $request, WizardFormInterface $wizard): ?WizardRuntimeResult
    {
        $isPost = $request->isMethod('POST');
        $held = $this->completion->heldResult(
            $wizard,
            refresh: $isPost,
            retryToken: $isPost && $request->request->has('fw_retry') ? $request->request->getString('_token') : null,
        );

        return match ($held?->type) {
            null => null,
            HeldResultType::NotFound => WizardRuntimeResult::notFound(),
            HeldResultType::Forbidden => WizardRuntimeResult::response(new Response('', Response::HTTP_FORBIDDEN)),
            HeldResultType::Redirect => WizardRuntimeResult::redirectOutOfFrame($request, (string) $held->redirectUrl),
            HeldResultType::SoldOut => WizardRuntimeResult::unavailable($wizard, self::SOLD_OUT, Response::HTTP_CONFLICT),
            HeldResultType::Show => WizardRuntimeResult::completed($wizard, $held->summary, $wizard->getShowSummary(), $held->status, $held->retryToken),
        };
    }

    /**
     * The translation key and parameters of a refused submission. A full option names its step, so the visitor
     * knows where to choose another one.
     *
     * @return array{string, array<string, string>}
     */
    private function refusalMessage(WizardFormInterface $wizard, CompletionOutcome $outcome): array
    {
        if ($outcome->rejectionMessage !== null) {
            return [$outcome->rejectionMessage, []];
        }
        foreach ($wizard->getSteps() as $step) {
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
    private function movedPastLastVisibleStep(FormFlowInterface $flow, WizardFormInterface $wizard, string $submittedStep): bool
    {
        $button = $flow->getClickedButton();
        if (! $button instanceof ButtonFlowInterface || $button->getName() !== 'next') {
            return false;
        }

        $data = $flow->getData();
        $visibility = $this->conditionEvaluator->visibleFields($wizard, WizardFlowData::fromArray(\is_array($data) ? $data : [])->steps);
        $steps = $flow->getCursor()->getSteps();
        $later = \array_slice($steps, (int) array_search($submittedStep, $steps, true) + 1);

        return $later !== [] && array_all($later, static fn (string $step): bool => ! $visibility->isStepVisible($step));
    }
}
