<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Completion;

use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceiptInterface;

/**
 * Result page state of a submission held by the completion gate, free of HTTP concerns.
 *
 * @internal
 */
final readonly class HeldResult
{
    private function __construct(
        public HeldResultType $type,
        public ?CompletionStatus $status = null,
        public ?WizardReceiptInterface $summary = null,
        public ?string $retryToken = null,
        public ?string $redirectUrl = null,
    ) {
    }

    public static function notFound(): self
    {
        return new self(HeldResultType::NotFound);
    }

    /**
     * A retry was requested with an invalid token.
     */
    public static function forbidden(): self
    {
        return new self(HeldResultType::Forbidden);
    }

    public static function soldOut(): self
    {
        return new self(HeldResultType::SoldOut);
    }

    public static function redirect(string $url): self
    {
        return new self(HeldResultType::Redirect, redirectUrl: $url);
    }

    public static function show(CompletionStatus $status, ?WizardReceiptInterface $summary, ?string $retryToken): self
    {
        return new self(HeldResultType::Show, $status, $summary, $retryToken);
    }
}
