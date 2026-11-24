<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Contract\Model;

use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;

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

    public function getStatus(): PaymentStatus;

    public function setStatus(PaymentStatus $status): static;

    public function getTotalAmountCents(): ?int;

    public function setTotalAmountCents(?int $cents): static;

    public function getCurrency(): string;

    public function setCurrency(string $currency): static;

    public function getTotalAmount(): ?string;

    public function getPaymentReference(): ?string;

    public function setPaymentReference(?string $ref): static;

    public function getProvider(): ?string;

    public function setProvider(?string $provider): static;

    public function getReturnUrlSigned(): ?string;

    public function setReturnUrlSigned(?string $returnUrlSigned): static;

    public function getPaymentStartedAt(): ?\DateTimeImmutable;

    public function setPaymentStartedAt(?\DateTimeImmutable $paymentStartedAt): static;

    public function getPaidAt(): ?\DateTimeImmutable;

    public function setPaidAt(?\DateTimeImmutable $paidAt): static;

    public function getHandledAt(): ?\DateTimeImmutable;

    public function setHandledAt(?\DateTimeImmutable $handledAt): static;

    public function getInternalNote(): ?string;

    public function setInternalNote(?string $internalNote): static;
}
