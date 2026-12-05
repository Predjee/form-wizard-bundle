<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Completion;

/**
 * What happened when a finished wizard was submitted, free of HTTP concerns.
 *
 * @internal
 */
final readonly class CompletionOutcome
{
    private function __construct(
        public CompletionOutcomeType $type,
        public ?string $redirectUrl = null,
        public ?string $unavailableReason = null,
        public ?string $rejectionMessage = null,
        public ?string $stepUuid = null,
    ) {
    }

    public static function completed(): self
    {
        return new self(CompletionOutcomeType::Completed);
    }

    /**
     * The completion gate continues elsewhere, usually at a payment provider.
     */
    public static function redirect(string $url): self
    {
        return new self(CompletionOutcomeType::Redirect, redirectUrl: $url);
    }

    /**
     * The gate could not start; the submission is held and its result page takes over.
     */
    public static function held(): self
    {
        return new self(CompletionOutcomeType::Held);
    }

    /**
     * A chosen option is full; the visitor can pick another one on the step named by `stepUuid`, when known.
     */
    public static function optionFull(?string $stepUuid = null): self
    {
        return new self(CompletionOutcomeType::OptionFull, stepUuid: $stepUuid);
    }

    /**
     * A data processor refused the answers; the visitor can change them.
     *
     * @param string $translationKey in the `yiggle_form_wizard` domain
     */
    public static function rejected(string $translationKey): self
    {
        return new self(CompletionOutcomeType::Rejected, rejectionMessage: $translationKey);
    }

    public static function unavailable(string $reason): self
    {
        return new self(CompletionOutcomeType::Unavailable, unavailableReason: $reason);
    }
}
