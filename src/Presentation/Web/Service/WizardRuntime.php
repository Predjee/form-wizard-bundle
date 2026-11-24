<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Presentation\Web\Service;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Form\Flow\ButtonFlowInterface;
use Symfony\Component\Form\Flow\FormFlowInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Application\Contract\CaptchaVerifierInterface;
use Yiggle\FormWizardBundle\Application\Contract\EventBusInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardPaymentInitiatorInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Application\Data\WizardFlowData;
use Yiggle\FormWizardBundle\Application\Event\WizardPaymentFailedEvent;
use Yiggle\FormWizardBundle\Application\Exception\CapacityExceeded;
use Yiggle\FormWizardBundle\Application\Security\ReturnUrlServiceInterface;
use Yiggle\FormWizardBundle\Application\Service\CapacityService;
use Yiggle\FormWizardBundle\Application\Service\PaymentInitiationFailed;
use Yiggle\FormWizardBundle\Application\Service\PaymentStatusProcessor;
use Yiggle\FormWizardBundle\Application\Service\ReceiptResolver;
use Yiggle\FormWizardBundle\Application\Service\WizardCompletionState;
use Yiggle\FormWizardBundle\Application\UseCase\CompleteWizard\CompleteWizard;
use Yiggle\FormWizardBundle\Application\UseCase\CompleteWizard\CompleteWizardRequest;
use Yiggle\FormWizardBundle\Domain\Contract\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;
use Yiggle\FormWizardBundle\Presentation\Web\Form\Flow\WizardFlowType;
use Yiggle\FormWizardBundle\Presentation\Web\Security\SpamGuard;

/**
 * @internal Runtime helper responsible for resolving wizard state during rendering.
 */
final readonly class WizardRuntime
{
    public function __construct(
        private FormFactoryInterface $formFactory,
        private WizardFormRepositoryInterface $wizardFormRepository,
        private ReceiptResolver $receiptResolver,
        private CompleteWizard $completeWizard,
        private WizardCompletionState $completionState,
        private ReturnUrlServiceInterface $returnUrlService,
        private ConditionEvaluatorInterface $conditionEvaluator,
        private PaymentStatusProcessor $paymentStatusProcessor,
        private WizardSubmissionRepositoryInterface $submissions,
        private WizardPaymentInitiatorInterface $paymentInitiator,
        private EventBusInterface $events,
        private WizardPrefill $prefill,
        private ?SpamGuard $spamGuard = null,
        private ?TranslatorInterface $translator = null,
        private LoggerInterface $logger = new NullLogger(),
        private ?CaptchaVerifierInterface $captcha = null,
        private ?CapacityService $capacity = null,
    ) {
    }

    /**
     * @param string|null $currency overrides the form's currency
     */
    public function run(Request $request, string $id, ?string $currency = null): WizardRuntimeResult
    {
        $wizard = $this->wizardFormRepository->findByUuid($id);
        if (! $wizard || ! $wizard->isPublished()) {
            return WizardRuntimeResult::notFound();
        }
        $currency ??= $wizard->getPaymentSettings()->getCurrency();

        $variantTemplate = $wizard->getRenderVariant()->template();

        $this->persistReturnUrl($request, $id);
        $this->prefill->capture($request, $wizard);

        if ($this->completionState->getSubmissionUuid($id) !== null) {
            return $this->renderPaymentResult($request, $wizard);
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

        $unavailable = $this->capacity?->unavailability($wizard);
        if ($unavailable !== null) {
            return $this->renderUnavailable($wizard, $id, $variantTemplate, $unavailable);
        }

        /** @var FormFlowInterface $flow */
        $flow = $this->formFactory->create(WizardFlowType::class, [], [
            'wizard' => $wizard,
        ]);

        $this->spamGuard?->observe($request, $id);
        if ($request->isMethod('POST') && $this->spamGuard?->isLimited($request) === true) {
            $this->logger->warning('Form wizard: rate limit reached, request not processed.', [
                'wizard' => $id,
                'ip' => $request->getClientIp(),
            ]);
            $flow->addError(new FormError($this->translator?->trans('yiggle_form_wizard.validation.rate_limited', [], 'yiggle_form_wizard') ?? 'Too many submissions, please try again later.'));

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

            if (! $this->passesCaptcha($request, $wizard)) {
                $this->logger->warning('Form wizard: captcha failed, submission not processed.', [
                    'wizard' => $id,
                    'ip' => $request->getClientIp(),
                ]);
                $flow->addError(new FormError($this->translator?->trans('yiggle_form_wizard.validation.captcha', [], 'yiggle_form_wizard') ?? 'Please confirm that you are not a robot.'));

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
            $suspicion = $this->spamGuard?->suspicion($request, $id);
            $this->spamGuard?->forget($request, $id);
            if ($suspicion !== null) {
                // Looks like the normal success to the sender, but nothing is stored or mailed.
                $this->logger->warning('Form wizard: submission blocked as spam.', [
                    'wizard' => $id,
                    'reason' => $suspicion,
                    'ip' => $request->getClientIp(),
                ]);
                $flow->getConfig()->getDataStorage()->clear();
                $this->prefill->forget($request, $wizard);
                $this->completionState->markCompleted($id);

                return WizardRuntimeResult::response(new RedirectResponse($this->resolveHostUrl($request, $id), Response::HTTP_SEE_OTHER));
            }
            $this->spamGuard?->countCompletion($request);

            try {
                $result = ($this->completeWizard)(new CompleteWizardRequest(
                    wizard: $wizard,
                    data: $finalData,
                    currency: $currency,
                ));
            } catch (CapacityExceeded $exception) {
                $this->logger->notice('Form wizard: submission refused, no places left.', [
                    'wizard' => $id,
                    'reason' => $exception->reason,
                ]);
                if ($exception->reason === CapacityService::OPTION_FULL) {
                    $flow->addError(new FormError($this->translator?->trans('yiggle_form_wizard.capacity.option_full', [], 'yiggle_form_wizard') ?? 'A chosen option is full.'));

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

                return $this->renderUnavailable($wizard, $id, $variantTemplate, $exception->reason, Response::HTTP_CONFLICT);
            } catch (PaymentInitiationFailed $exception) {
                $this->completionState->markPaymentResult($id, $exception->submissionUuid, PaymentStatus::Failed);
                $flow->getConfig()->getDataStorage()->clear();
                $this->prefill->forget($request, $wizard);

                return $this->renderPaymentResult($request, $wizard);
            }

            if ($wizard->getShowSummary()) {
                $this->completionState->storeSummary($id, $receipt);
            }

            $flow->getConfig()->getDataStorage()->clear();
            $this->prefill->forget($request, $wizard);

            if ($result->requiresPaymentRedirect()) {
                $paymentUrl = (string) $result->paymentUrl;

                $response = new RedirectResponse($paymentUrl, Response::HTTP_SEE_OTHER);

                if ($request->headers->has('Turbo-Frame')) {
                    $response->headers->set('Turbo-Location', $paymentUrl);
                }

                return WizardRuntimeResult::response($response);
            }

            $this->completionState->markCompleted($id);

            return WizardRuntimeResult::response(
                new RedirectResponse($this->resolveHostUrl($request, $id), Response::HTTP_SEE_OTHER)
            );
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

    private function renderPaymentResult(Request $request, WizardFormInterface $wizard): WizardRuntimeResult
    {
        $id = $wizard->getUuid();
        $uuid = $this->completionState->getSubmissionUuid($id);
        $submission = $uuid !== null ? $this->submissions->findByUuid($uuid) : null;
        if ($submission === null || $submission->getForm()->getUuid() !== $id) {
            return WizardRuntimeResult::notFound();
        }

        try {
            $status = $this->completionState->consumePaymentStatus($id);
            if ($status === null || $request->isMethod('POST')) {
                $status = $this->paymentStatusProcessor->processBySubmissionUuid($submission->getUuid())
                    ?? PaymentStatus::Pending;
            }
        } catch (\Throwable) {
            $status = PaymentStatus::Pending;
        }

        $retryToken = $this->completionState->getRetryToken($id);
        if ($request->isMethod('POST') && $request->request->has('fw_retry')) {
            if (! hash_equals($retryToken, $request->request->getString('_token'))) {
                return WizardRuntimeResult::response(new Response('', Response::HTTP_FORBIDDEN));
            }

            if (\in_array($status, [PaymentStatus::Cancelled, PaymentStatus::Failed, PaymentStatus::Expired], true)) {
                try {
                    $paymentUrl = $this->paymentInitiator->startPayment($wizard, $submission);
                    $this->completionState->markPaymentResult($id, $submission->getUuid(), PaymentStatus::Pending);
                    $response = new RedirectResponse($paymentUrl, Response::HTTP_SEE_OTHER);
                    if ($request->headers->has('Turbo-Frame')) {
                        $response->headers->set('Turbo-Location', $paymentUrl);
                    }

                    return WizardRuntimeResult::response($response);
                } catch (\Throwable $exception) {
                    $status = PaymentStatus::Failed;
                    $submission->setStatus($status);
                    $this->submissions->save($submission);
                    $this->events->dispatch(new WizardPaymentFailedEvent($wizard, $submission, $exception));
                }
            }
        }

        return WizardRuntimeResult::render(
            wizard: $wizard,
            wizardId: $id,
            form: null,
            receipt: $this->completionState->getSummary($id),
            isCompleted: true,
            variantTemplate: $wizard->getRenderVariant()->template(),
            showReceipt: $wizard->getShowSummary(),
            completionStatus: $status,
            retryToken: \in_array($status, [PaymentStatus::Cancelled, PaymentStatus::Failed, PaymentStatus::Expired], true)
                ? $retryToken : null,
        );
    }

    private function persistReturnUrl(Request $request, string $id): void
    {
        $session = $request->getSession();
        $key = 'fw_return_to_' . $id;

        if ($request->query->has('return_to')) {
            $returnTo = $this->returnUrlService->resolveReturnTo($request);
            if ($returnTo !== null) {
                $session->set($key, $returnTo);
            }

            return;
        }

        if ($request->isMethod('GET') && ! $session->has($key)) {
            $hostUrl = $request->getSchemeAndHttpHost() . $request->getPathInfo();
            if (! str_starts_with($request->getPathInfo(), '/_wizard/')) {
                $session->set($key, $hostUrl);
            }
        }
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
        if ($this->captcha === null || ! $wizard->isCaptchaEnabled()) {
            return true;
        }

        $token = $request->request->get($this->captcha->responseField());

        return \is_string($token) && $this->captcha->verify($token, $request->getClientIp());
    }

    private function resolveHostUrl(Request $request, string $id): string
    {
        $fromSession = $request->getSession()->get('fw_return_to_' . $id);
        if (\is_string($fromSession)) {
            $fromSession = $this->returnUrlService->normalize($fromSession);
            if (
                $fromSession !== null
                && (str_starts_with($fromSession, '/') || $this->returnUrlService->isSameHostAbsoluteUrl($fromSession, $request))
            ) {
                return $fromSession;
            }
        }

        return $this->returnUrlService->resolveReturnTo($request)
            ?? $request->getSchemeAndHttpHost() . $request->getPathInfo();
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
