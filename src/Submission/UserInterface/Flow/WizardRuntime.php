<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Flow;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Form\Flow\ButtonFlowInterface;
use Symfony\Component\Form\Flow\FormFlowInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\RedirectResponse;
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
use Yiggle\Hive\Submission\Application\Security\ReturnUrlServiceInterface;
use Yiggle\Hive\Submission\UserInterface\Form\Flow\WizardFlowType;
use Yiggle\Hive\Submission\UserInterface\HttpCache\VisitorSession;
use Yiggle\Hive\Submission\UserInterface\Security\SpamGuard;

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
        private ReturnUrlServiceInterface $returnUrlService,
        private ConditionEvaluatorInterface $conditionEvaluator,
        private WizardPrefill $prefill,
        private CommerceFeature $commerce,
        private ?SpamGuard $spamGuard = null,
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
        $currency ??= $this->commerce->currency($wizard);

        $variantTemplate = $wizard->getRenderVariant()->template();
        $spamGuard = $preview ? null : $this->spamGuard;

        if (! $preview) {
            $this->persistReturnUrl($request, $id);
        }
        $this->prefill->capture($request, $wizard);

        $held = $preview ? null : $this->renderHeldResult($request, $wizard);
        if ($held !== null) {
            return $held;
        }

        if ($this->completionState->consume($id)) {
            $summary = $this->completionState->getSummary($id) ?? null;

            return WizardRuntimeResult::render(
                wizard: $wizard,
                wizardId: $id,
                form: null,
                receipt: $summary,
                isCompleted: true,
                variantTemplate: $variantTemplate,
                showReceipt: $summary !== null && $wizard->getShowSummary(),
            );
        }

        $unavailable = $preview ? null : $this->completion->unavailability($wizard);
        if ($unavailable !== null) {
            return $this->renderUnavailable($wizard, $id, $variantTemplate, $unavailable);
        }

        /** @var FormFlowInterface $flow */
        $flow = $this->formFactory->create(WizardFlowType::class, [], [
            'wizard' => $wizard,
        ]);

        $spamGuard?->observe($request, $id);
        if ($request->isMethod('POST') && $spamGuard?->isLimited($request) === true) {
            return $this->renderRateLimited($request, $flow, $wizard, $id, $variantTemplate);
        }

        $submittedStep = $flow->getCursor()->getCurrentStep();
        $flow->handleRequest($request);

        $receipt = $this->receiptResolver->fromFlow($flow, $wizard);
        $showReceipt = \count($receipt->getLines()) > 0;

        if ($flow->isSubmitted() && $flow->isValid() && ($flow->isFinished() || $this->movedPastLastVisibleStep($flow, $wizard, $submittedStep))) {
            // The storage only holds steps saved by an earlier move, so the answers of the step that was just
            // submitted live in the flow data. Finishing through skipped steps leaves stale storage behind.
            $stored = $flow->getConfig()->getDataStorage()->load();
            $current = $flow->getData();
            $finalArray = array_replace(\is_array($stored) ? $stored : [], \is_array($current) ? $current : []);
            $finalData = WizardFlowData::fromArray($finalArray);

            if ($preview) {
                return $this->finishPreview($request, $flow, $wizard, $receipt);
            }

            if (! $this->passesCaptcha($request, $wizard)) {
                $this->logger->warning('Form wizard: captcha failed, submission not processed.', [
                    'wizard' => $id,
                    'network' => self::network($request),
                ]);
                $flow->addError(new FormError($this->translator?->trans('yiggle_hive.submission.validation.captcha', [], 'yiggle_hive') ?? 'Please confirm that you are not a robot.'));

                return WizardRuntimeResult::render(
                    wizard: $wizard,
                    wizardId: $id,
                    form: $flow->createView(),
                    receipt: $receipt,
                    isCompleted: false,
                    variantTemplate: $variantTemplate,
                    showReceipt: $showReceipt,
                    status: Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }
            $suspicion = $spamGuard?->suspicion($request, $id);
            $spamGuard?->forget($request, $id);
            if ($suspicion !== null) {
                // Looks like the normal success to the sender, but nothing is stored or mailed.
                $this->logger->warning('Form wizard: submission blocked as spam.', [
                    'wizard' => $id,
                    'reason' => $suspicion,
                    'network' => self::network($request),
                ]);
                $flow->getConfig()->getDataStorage()->clear();
                $this->prefill->forget($request, $wizard);
                $this->completion->discard($wizard);

                return WizardRuntimeResult::response(new RedirectResponse($this->resolveHostUrl($request, $id), Response::HTTP_SEE_OTHER));
            }
            if ($spamGuard?->claimCompletion($request) === false) {
                return $this->renderRateLimited($request, $flow, $wizard, $id, $variantTemplate);
            }

            $outcome = $this->completion->complete(
                wizard: $wizard,
                data: $finalData,
                currency: $currency,
                returnUrl: $this->resolveReturnUrl($request, $id),
                summary: $receipt,
            );

            if ($outcome->type === CompletionOutcomeType::OptionFull || $outcome->type === CompletionOutcomeType::Rejected) {
                [$message, $parameters] = $this->refusalMessage($wizard, $outcome);
                $this->logger->notice('Form wizard: submission refused.', [
                    'wizard' => $id,
                    'reason' => $message,
                ]);
                $flow->addError(new FormError($this->translator?->trans($message, $parameters, 'yiggle_hive') ?? $message));

                return WizardRuntimeResult::render(
                    wizard: $wizard,
                    wizardId: $id,
                    form: $flow->createView(),
                    receipt: $receipt,
                    isCompleted: false,
                    variantTemplate: $variantTemplate,
                    showReceipt: $showReceipt,
                    status: Response::HTTP_CONFLICT,
                );
            }

            $flow->getConfig()->getDataStorage()->clear();

            if ($outcome->type === CompletionOutcomeType::Unavailable) {
                $this->logger->notice('Form wizard: submission refused, no places left.', [
                    'wizard' => $id,
                    'reason' => $outcome->unavailableReason,
                ]);

                return $this->renderUnavailable($wizard, $id, $variantTemplate, (string) $outcome->unavailableReason, Response::HTTP_CONFLICT);
            }

            $this->prefill->forget($request, $wizard);

            return match ($outcome->type) {
                CompletionOutcomeType::Held => $this->renderHeldResult($request, $wizard) ?? WizardRuntimeResult::notFound(),
                CompletionOutcomeType::Redirect => $this->redirectOutOfFrame($request, (string) $outcome->redirectUrl),
                default => WizardRuntimeResult::response(
                    new RedirectResponse($this->resolveHostUrl($request, $id), Response::HTTP_SEE_OTHER)
                ),
            };
        }

        $status = ($flow->getStepForm()->isSubmitted() && ! $flow->getStepForm()->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return WizardRuntimeResult::render(
            wizard: $wizard,
            wizardId: $id,
            form: $flow->getStepForm()->createView(),
            receipt: $receipt,
            isCompleted: false,
            variantTemplate: $variantTemplate,
            showReceipt: $showReceipt,
            status: $status,
        );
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

        return WizardRuntimeResult::response(new RedirectResponse($request->getSchemeAndHttpHost() . $request->getPathInfo(), Response::HTTP_SEE_OTHER));
    }

    /**
     * Result page of a submission held by the completion gate, for example while a payment is open.
     */
    private function renderRateLimited(Request $request, FormFlowInterface $flow, WizardFormInterface $wizard, string $id, string $variantTemplate): WizardRuntimeResult
    {
        $this->logger->warning('Form wizard: rate limit reached, request not processed.', [
            'wizard' => $id,
            'network' => self::network($request),
        ]);
        $flow->addError(new FormError($this->translator?->trans('yiggle_hive.submission.validation.rate_limited', [], 'yiggle_hive') ?? 'Too many submissions, please try again later.'));

        return WizardRuntimeResult::render(
            wizard: $wizard,
            wizardId: $id,
            form: $flow->createView(),
            receipt: $this->receiptResolver->fromFlow($flow, $wizard),
            isCompleted: false,
            variantTemplate: $variantTemplate,
            showReceipt: false,
            status: Response::HTTP_TOO_MANY_REQUESTS,
        );
    }

    private function renderHeldResult(Request $request, WizardFormInterface $wizard): ?WizardRuntimeResult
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
            HeldResultType::Redirect => $this->redirectOutOfFrame($request, (string) $held->redirectUrl),
            HeldResultType::SoldOut => $this->renderUnavailable($wizard, $wizard->getUuid(), $wizard->getRenderVariant()->template(), self::SOLD_OUT, Response::HTTP_CONFLICT),
            HeldResultType::Show => WizardRuntimeResult::render(
                wizard: $wizard,
                wizardId: $wizard->getUuid(),
                form: null,
                receipt: $held->summary,
                isCompleted: true,
                variantTemplate: $wizard->getRenderVariant()->template(),
                showReceipt: $wizard->getShowSummary(),
                completionStatus: $held->status,
                retryToken: $held->retryToken,
            ),
        };
    }

    /**
     * Leaves the Turbo frame as well, because the target is usually another site (a payment provider).
     */
    private function redirectOutOfFrame(Request $request, string $url): WizardRuntimeResult
    {
        $response = new RedirectResponse($url, Response::HTTP_SEE_OTHER);
        if ($request->headers->has('Turbo-Frame')) {
            $response->headers->set('Turbo-Location', $url);
        }

        return WizardRuntimeResult::response($response);
    }

    private function persistReturnUrl(Request $request, string $id): void
    {
        $session = $request->getSession();
        $key = 'fw_return_to_' . $id;

        if ($request->query->has('return_to')) {
            $returnTo = $this->returnUrlService->resolveReturnTo($request->getHost(), $this->requestedReturnUrl($request));
            if ($returnTo !== null) {
                $session->set($key, $returnTo);
            }

            return;
        }

        // A first view writes nothing (ADR 018); posts fall back to their own page or the referring page anyway.
        if ($request->isMethod('GET') && VisitorSession::exists($request) && ! $session->has($key)) {
            $hostUrl = $request->getSchemeAndHttpHost() . $request->getPathInfo();
            if (! str_starts_with($request->getPathInfo(), '/_wizard/')) {
                $session->set($key, $hostUrl);
            }
        }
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

    private function renderUnavailable(WizardFormInterface $wizard, string $id, string $variantTemplate, string $reason, int $status = Response::HTTP_OK): WizardRuntimeResult
    {
        return WizardRuntimeResult::render(
            wizard: $wizard,
            wizardId: $id,
            form: null,
            receipt: null,
            isCompleted: false,
            variantTemplate: $variantTemplate,
            showReceipt: false,
            status: $status,
            unavailable: $reason,
        );
    }

    private function passesCaptcha(Request $request, WizardFormInterface $wizard): bool
    {
        $field = $this->completion->captchaResponseField($wizard);
        $token = $field !== null ? $request->request->get($field) : null;

        return $this->completion->passesCaptcha($wizard, \is_string($token) ? $token : null, $request->getClientIp());
    }

    private function resolveHostUrl(Request $request, string $id): string
    {
        return $this->resolveReturnUrl($request, $id)
            ?? $request->getSchemeAndHttpHost() . $request->getPathInfo();
    }

    /**
     * The page the visitor came from: the one stored for this wizard, else the requested one, on this host only.
     */
    private function resolveReturnUrl(Request $request, string $id): ?string
    {
        $stored = $request->getSession()->get('fw_return_to_' . $id);

        return $this->returnUrlService->resolveReturnTo(
            $request->getHost(),
            \is_string($stored) ? $stored : null,
            $this->requestedReturnUrl($request),
        );
    }

    private function requestedReturnUrl(Request $request): ?string
    {
        $candidate = $request->query->get('return_to') ?? $request->headers->get('referer');

        return \is_string($candidate) ? $candidate : null;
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

    /**
     * The visitor's network without the host part: enough to spot abuse from one place, not personal data in logs.
     */
    private static function network(Request $request): ?string
    {
        $ip = $request->getClientIp();

        return $ip === null ? null : IpUtils::anonymize($ip);
    }
}
