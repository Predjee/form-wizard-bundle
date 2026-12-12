<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Model;

use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * A submission as hosts read it. The changes are the bundle's own and `@internal`; only the bundle implements this
 * interface, so a minor release may add methods.
 *
 * @api
 * @use-only
 */
interface SubmissionInterface
{
    public function getUuid(): string;

    /**
     * The short code people read out or type, such as `K7M4-Q2XP`; unique, unlike the UUID meant for people.
     */
    public function getReference(): string;

    public function getForm(): FormInterface;

    /**
     * @return array<string, mixed>
     */
    public function getData(): array;

    public function getCreatedAt(): \DateTimeImmutable;

    public function getStatus(): SubmissionStatus;

    public function getCompletedAt(): ?\DateTimeImmutable;

    public function getTotalAmountMinor(): ?int;

    public function getCurrency(): string;

    public function getTotalAmount(): ?string;

    /**
     * The page the form was submitted from; its origin is used for links in mails.
     */
    public function getReturnUrl(): ?string;

    /**
     * Since when a submission awaiting an external step (such as a payment) holds its capacity place; null until
     * that step starts, the creation moment counts then.
     */
    public function getHoldStartedAt(): ?\DateTimeImmutable;

    public function getHandledAt(): ?\DateTimeImmutable;

    public function getInternalNote(): ?string;

    /**
     * The steps and questions the answers belong to, also after the form changed.
     */
    public function getDefinition(): FormDefinition;

    /**
     * True when the definition was rebuilt from the form at the upgrade to 0.6, for a submission placed before.
     */
    public function isDefinitionReconstructed(): bool;

    /**
     * The form with the steps and questions the person answered.
     *
     * @internal
     */
    public function answeredForm(?FormInterface $live = null): FormInterface;

    /**
     * @internal
     *
     * @param array<string, mixed> $data
     */
    public function recordAnswers(array $data, SearchText $searchText, AnswerKeys $answerKeys): void;

    /**
     * @internal
     */
    public function price(int $totalAmountMinor, string $currency): void;

    /**
     * @internal
     */
    public function returnTo(?string $returnUrl): void;

    /**
     * @internal
     */
    public function awaitPayment(): void;

    /**
     * Stamps `completedAt` the first time.
     *
     * @internal
     */
    public function complete(): void;

    /**
     * Withdraws the registration; the record and its answers stay.
     *
     * @internal
     */
    public function cancel(): void;

    /**
     * Restarts the capacity hold, e.g. when a new payment attempt starts.
     *
     * @internal
     */
    public function startHold(\DateTimeImmutable $at): void;

    /**
     * @internal
     *
     * @throws FollowUpIsOff
     */
    public function markHandled(\DateTimeImmutable $at): void;

    /**
     * @internal
     *
     * @throws FollowUpIsOff
     */
    public function markUnhandled(): void;

    /**
     * @internal
     */
    public function writeNote(?string $note): void;

    /**
     * @internal
     */
    public function anonymize(): void;
}
