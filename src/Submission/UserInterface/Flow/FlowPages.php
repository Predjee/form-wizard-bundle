<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Flow;

use Symfony\Component\Form\Flow\ButtonFlowInterface;
use Symfony\Component\Form\Flow\FormFlowInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Submission\Application\Flow\SubmissionFlowData;
use Yiggle\Hive\Submission\Application\Receipt\ReceiptResolver;
use Yiggle\Hive\Submission\UserInterface\Form\Flow\SubmissionFlowType;

/**
 * The Symfony form flow of a website form: opening it, knowing when the visitor sent the last step, and the step
 * pages it shows, the current one or one with a message for the visitor.
 *
 * @internal
 */
final readonly class FlowPages
{
    private const string DOMAIN = 'yiggle_hive';

    public function __construct(
        private FormFactoryInterface $formFactory,
        private ReceiptResolver $receipts,
        private ConditionEvaluatorInterface $conditions,
        private ?TranslatorInterface $translator = null,
    ) {
    }

    /**
     * @return FormFlowInterface<mixed>
     */
    public function open(FormInterface $hiveForm): FormFlowInterface
    {
        $flow = $this->formFactory->create(SubmissionFlowType::class, [], [
            'hive_form' => $hiveForm,
        ]);

        return $flow instanceof FormFlowInterface ? $flow : throw new \LogicException(\sprintf('%s builds a form flow.', SubmissionFlowType::class));
    }

    /**
     * Whether the visitor sent the last step. Symfony's flow resets itself when "Next" only finds skipped steps, but
     * does not report that as finished.
     *
     * @param FormFlowInterface<mixed> $flow
     * @param string                   $submittedStep the step the flow was on before it handled the request
     */
    public function isFinished(FormFlowInterface $flow, FormInterface $hiveForm, string $submittedStep): bool
    {
        return $flow->isSubmitted() && $flow->isValid() && ($flow->isFinished() || $this->movedPastLastVisibleStep($flow, $hiveForm, $submittedStep));
    }

    /**
     * @param FormFlowInterface<mixed> $flow
     */
    public function receiptOf(FormFlowInterface $flow, FormInterface $hiveForm): ReceiptInterface
    {
        return $this->receipts->fromFlow($flow, $hiveForm);
    }

    /**
     * The current step; a step that was sent with errors answers 422.
     *
     * @param FormFlowInterface<mixed> $flow
     */
    public function current(FormInterface $hiveForm, FormFlowInterface $flow, ReceiptInterface $receipt): SubmissionFlowResult
    {
        $step = $flow->getStepForm();
        $status = $step->isSubmitted() && ! $step->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        return $this->steps($hiveForm, $step->createView(), $receipt, $status);
    }

    /**
     * The step again, with a message on the whole form.
     *
     * @param FormFlowInterface<mixed> $flow
     * @param array<string, string>    $parameters
     * @param string|null              $fallback   the message without a translator; the key when null
     */
    public function refused(
        FormInterface $hiveForm,
        FormFlowInterface $flow,
        ReceiptInterface $receipt,
        string $message,
        int $status,
        array $parameters = [],
        ?string $fallback = null,
    ): SubmissionFlowResult {
        $flow->addError(new FormError($this->translator?->trans($message, $parameters, self::DOMAIN) ?? $fallback ?? $message));

        return $this->steps($hiveForm, $flow->createView(), $receipt, $status);
    }

    /**
     * @param FormFlowInterface<mixed> $flow
     */
    public function rateLimited(FormInterface $hiveForm, FormFlowInterface $flow): SubmissionFlowResult
    {
        $flow->addError(new FormError($this->translator?->trans('yiggle_hive.submission.validation.rate_limited', [], self::DOMAIN) ?? 'Too many submissions, please try again later.'));

        return SubmissionFlowResult::steps($hiveForm, $flow->createView(), $this->receiptOf($flow, $hiveForm), false, Response::HTTP_TOO_MANY_REQUESTS);
    }

    /**
     * @param FormFlowInterface<mixed> $flow
     */
    private function movedPastLastVisibleStep(FormFlowInterface $flow, FormInterface $hiveForm, string $submittedStep): bool
    {
        $button = $flow->getClickedButton();
        if (! $button instanceof ButtonFlowInterface || $button->getName() !== 'next') {
            return false;
        }

        $data = $flow->getData();
        $visibility = $this->conditions->visibleFields($hiveForm, SubmissionFlowData::fromArray(\is_array($data) ? $data : [])->steps);
        $steps = $flow->getCursor()->getSteps();
        $later = \array_slice($steps, (int) array_search($submittedStep, $steps, true) + 1);

        return $later !== [] && array_all($later, static fn (string $step): bool => ! $visibility->isStepVisible($step));
    }

    /**
     * The receipt shows once it has lines.
     */
    private function steps(FormInterface $hiveForm, FormView $form, ReceiptInterface $receipt, int $status): SubmissionFlowResult
    {
        return SubmissionFlowResult::steps($hiveForm, $form, $receipt, \count($receipt->getLines()) > 0, $status);
    }
}
