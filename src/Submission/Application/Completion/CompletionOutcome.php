<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Completion;

use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * Free of HTTP concerns.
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
     * Usually at a payment provider.
     */
    public static function redirect(string $url): self
    {
        return new self(CompletionOutcomeType::Redirect, redirectUrl: $url);
    }

    /**
     * The submission is held and its result page takes over.
     */
    public static function held(): self
    {
        return new self(CompletionOutcomeType::Held);
    }

    /**
     * The visitor can pick another on the step named by `stepUuid`, when known.
     */
    public static function optionFull(?string $stepUuid = null): self
    {
        return new self(CompletionOutcomeType::OptionFull, stepUuid: $stepUuid);
    }

    /**
     * The visitor can change the answers.
     *
     * @param string $translationKey in the `yiggle_hive` domain
     */
    public static function rejected(string $translationKey): self
    {
        return new self(CompletionOutcomeType::Rejected, rejectionMessage: $translationKey);
    }

    public static function unavailable(string $reason): self
    {
        return new self(CompletionOutcomeType::Unavailable, unavailableReason: $reason);
    }

    /**
     * In the `yiggle_hive` domain; a full option names its step, so the visitor knows where to choose another.
     *
     * @return array{string, array<string, string>} translation key and parameters
     */
    public function refusalMessage(FormInterface $form): array
    {
        if ($this->rejectionMessage !== null) {
            return [$this->rejectionMessage, []];
        }
        foreach ($form->getSteps() as $step) {
            if ($this->stepUuid !== null && $step->getUuid() === $this->stepUuid && $step->getTitle() !== '') {
                return ['yiggle_hive.submission.capacity.option_full_on_step', [
                    '%step%' => $step->getTitle(),
                ]];
            }
        }

        return ['yiggle_hive.submission.capacity.option_full', []];
    }

    /**
     * The visitor can change the answers and send them again.
     */
    public function isRefusal(): bool
    {
        return $this->type === CompletionOutcomeType::OptionFull || $this->type === CompletionOutcomeType::Rejected;
    }
}
