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

/**
 * What the wizard runtime answers: a page to render with its view data, a ready response, or not found.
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
     * Leaves the Turbo frame as well, because the target is usually another site (a payment provider).
     */
    public static function redirectOutOfFrame(Request $request, string $url): self
    {
        $response = new RedirectResponse($url, Response::HTTP_SEE_OTHER);
        if ($request->headers->has('Turbo-Frame')) {
            $response->headers->set('Turbo-Location', $url);
        }

        return self::response($response);
    }

    /**
     * The steps of the wizard with the given form view.
     */
    public static function steps(FormInterface $hiveForm, FormView $form, ?ReceiptInterface $receipt, bool $showReceipt, int $status = Response::HTTP_OK): self
    {
        return self::render($hiveForm, $hiveForm->getUuid(), $form, $receipt, false, $hiveForm->getRenderVariant()->template(), $showReceipt, $status);
    }

    /**
     * The success page, with the receipt of what was ordered when there is one to show.
     */
    public static function completed(FormInterface $hiveForm, ?ReceiptInterface $summary, bool $showReceipt, ?CompletionStatus $status = null, ?string $retryToken = null): self
    {
        return self::render($hiveForm, $hiveForm->getUuid(), null, $summary, true, $hiveForm->getRenderVariant()->template(), $showReceipt, completionStatus: $status, retryToken: $retryToken);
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
        ], $status);
    }
}
