<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Flow;

use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionStatus;
use Yiggle\Hive\Submission\Application\Completion\CompletionSummary;
use Yiggle\Hive\Submission\Application\Summary\AnswerSummary;

/**
 * What the submission flow answers: a page to render with its view data, a ready response, or not found.
 *
 * @internal
 */
final readonly class SubmissionFlowResult
{
    /**
     * @param array<string, mixed> $viewData
     */
    private function __construct(
        public bool $notFound,
        public ?Response $response,
        public array $viewData,
        public int $status,
    ) {
    }

    public static function notFound(): self
    {
        return new self(true, null, [], Response::HTTP_NOT_FOUND);
    }

    public static function response(Response $response): self
    {
        return new self(false, $response, [], $response->getStatusCode());
    }

    public static function redirect(string $url): self
    {
        return self::response(new RedirectResponse($url, Response::HTTP_SEE_OTHER));
    }

    /**
     * Sends the whole page to another site, usually a payment provider. A Turbo frame cannot follow such a redirect,
     * so it gets a link that its frame-exit controller follows at once.
     */
    public static function redirectOutOfFrame(Request $request, FormInterface $hiveForm, string $url): self
    {
        $scheme = strtolower((string) parse_url($url, \PHP_URL_SCHEME));
        if (! \in_array($scheme, ['https', 'http'], true)) {
            throw new \UnexpectedValueException('A form only leaves for an http or https address.');
        }
        if (! $request->headers->has('Turbo-Frame')) {
            return self::redirect($url);
        }

        return self::render($hiveForm, $hiveForm->getUuid(), null, null, false, $hiveForm->getRenderVariant()->template(), false, leaveTo: $url);
    }

    /**
     * The steps of the form with the given form view.
     */
    public static function steps(FormInterface $hiveForm, FormView $form, ?ReceiptInterface $receipt, bool $showReceipt, int $status = Response::HTTP_OK): self
    {
        return self::render($hiveForm, $hiveForm->getUuid(), $form, $receipt, false, $hiveForm->getRenderVariant()->template(), $showReceipt, $status);
    }

    /**
     * The success page, with a summary of the answers and the receipt when the form shows one.
     */
    public static function completed(FormInterface $hiveForm, ?CompletionSummary $summary, ?CompletionStatus $status = null, ?string $retryToken = null): self
    {
        $summary = $hiveForm->getShowSummary() ? $summary : null;

        return self::render($hiveForm, $hiveForm->getUuid(), null, $summary?->receipt, true, $hiveForm->getRenderVariant()->template(), $summary?->receipt !== null, completionStatus: $status, retryToken: $retryToken, answers: $summary?->answers);
    }

    /**
     * The reason the form takes no answers now, instead of its steps.
     */
    public static function unavailable(FormInterface $hiveForm, string $reason, int $status = Response::HTTP_OK): self
    {
        return self::render($hiveForm, $hiveForm->getUuid(), null, null, false, $hiveForm->getRenderVariant()->template(), false, $status, unavailable: $reason);
    }

    public static function render(
        mixed $hiveForm,
        string $formId,
        ?FormView $form,
        ?ReceiptInterface $receipt,
        bool $isCompleted,
        string $variantTemplate,
        bool $showReceipt,
        int $status = Response::HTTP_OK,
        ?CompletionStatus $completionStatus = null,
        ?string $retryToken = null,
        ?string $unavailable = null,
        ?string $leaveTo = null,
        ?AnswerSummary $answers = null,
    ): self {
        return new self(false, null, [
            'hiveForm' => $hiveForm,
            'formId' => $formId,
            'form' => $form,
            'receipt' => $receipt,
            'isCompleted' => $isCompleted,
            'completionStatus' => $completionStatus?->value,
            'retryToken' => $retryToken,
            'variantTemplate' => $variantTemplate,
            'showReceipt' => $showReceipt,
            'unavailable' => $unavailable,
            'leaveTo' => $leaveTo,
            'answers' => $answers,
        ], $status);
    }
}
