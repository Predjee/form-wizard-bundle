<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Domain\Model;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * Hosts extend BaseWizardSubmission and never implement this interface, so a minor release may add methods (ADR 005).
 *
 * @api
 * @use-only
 */
interface WizardSubmissionInterface
{
    public function getUuid(): string;

    public function getForm(): WizardFormInterface;

    public function setForm(WizardFormInterface $form): static;

    /**
     * @return array<string, mixed>
     */
    public function getData(): array;

    /**
     * @param array<string, mixed> $data
     */
    public function setData(array $data): static;

    public function getCreatedAt(): \DateTimeImmutable;

    public function getStatus(): SubmissionStatus;

    /**
     * Sets the status and stamps `completedAt` the first time the submission completes.
     */
    public function setStatus(SubmissionStatus $status): static;

    public function getCompletedAt(): ?\DateTimeImmutable;

    public function getTotalAmountCents(): ?int;

    public function setTotalAmountCents(?int $cents): static;

    public function getCurrency(): string;

    public function setCurrency(string $currency): static;

    public function getTotalAmount(): ?string;

    /**
     * The page the form was submitted from; its origin is used for links in mails.
     */
    public function getReturnUrl(): ?string;

    public function setReturnUrl(?string $returnUrl): static;

    /**
     * Since when a submission awaiting an external step (such as a payment) holds its capacity place; null until
     * that step starts, the creation moment counts then.
     */
    public function getHoldStartedAt(): ?\DateTimeImmutable;

    /**
     * Restarts the capacity hold, e.g. when a new payment attempt starts.
     */
    public function startHold(\DateTimeImmutable $at): static;

    public function getHandledAt(): ?\DateTimeImmutable;

    public function setHandledAt(?\DateTimeImmutable $handledAt): static;

    public function getInternalNote(): ?string;

    public function setInternalNote(?string $internalNote): static;
}
