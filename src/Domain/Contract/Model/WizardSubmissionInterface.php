<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Contract\Model;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Domain\Submission\SubmissionStatus;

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
     * @return list<SubmissionPayment> oldest first
     */
    public function getPayments(): array;

    public function getLatestPayment(): ?SubmissionPayment;

    public function addPayment(SubmissionPayment $payment): static;

    public function getHandledAt(): ?\DateTimeImmutable;

    public function setHandledAt(?\DateTimeImmutable $handledAt): static;

    public function getInternalNote(): ?string;

    public function setInternalNote(?string $internalNote): static;
}
