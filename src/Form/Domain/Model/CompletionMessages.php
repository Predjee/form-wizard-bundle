<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * Texts around submitting: the submit button and the success, payment pending and payment failed pages.
 *
 * @internal
 */
#[ORM\Embeddable]
final class CompletionMessages
{
    /**
     * @param array<string, mixed>|null $successLink
     */
    public function __construct(
        #[ORM\Column(name: 'submit_label', type: 'string', length: 150, nullable: true)]
        private ?string $submitLabel = null,
        #[ORM\Column(name: 'success_title', type: 'string', length: 255, nullable: true)]
        private ?string $successTitle = null,
        #[ORM\Column(name: 'success_text', type: 'text', nullable: true)]
        private ?string $successText = null,
        #[ORM\Column(name: 'success_link', type: 'json', nullable: true)]
        private ?array $successLink = null,
        #[ORM\Column(name: 'payment_pending_title', type: 'string', length: 255, nullable: true)]
        private ?string $paymentPendingTitle = null,
        #[ORM\Column(name: 'payment_pending_text', type: 'text', nullable: true)]
        private ?string $paymentPendingText = null,
        #[ORM\Column(name: 'payment_failed_title', type: 'string', length: 255, nullable: true)]
        private ?string $paymentFailedTitle = null,
        #[ORM\Column(name: 'payment_failed_text', type: 'text', nullable: true)]
        private ?string $paymentFailedText = null
    ) {
    }

    public function getSubmitLabel(): ?string
    {
        return $this->submitLabel;
    }

    public function getSuccessTitle(): ?string
    {
        return $this->successTitle;
    }

    public function getSuccessText(): ?string
    {
        return $this->successText;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSuccessLink(): ?array
    {
        return $this->successLink;
    }

    /**
     * Whether visitors go on to a chosen page after sending, instead of seeing the thank-you step.
     */
    public function sendsVisitorsAway(): bool
    {
        $target = $this->successLink['href'] ?? null;

        return \is_string($target) && $target !== '';
    }

    public function getPaymentPendingTitle(): ?string
    {
        return $this->paymentPendingTitle;
    }

    public function getPaymentPendingText(): ?string
    {
        return $this->paymentPendingText;
    }

    public function getPaymentFailedTitle(): ?string
    {
        return $this->paymentFailedTitle;
    }

    public function getPaymentFailedText(): ?string
    {
        return $this->paymentFailedText;
    }

    public function withSubmitLabel(?string $submitLabel): self
    {
        $clone = clone $this;
        $clone->submitLabel = $submitLabel;

        return $clone;
    }

    public function withSuccessTitle(?string $successTitle): self
    {
        $clone = clone $this;
        $clone->successTitle = $successTitle;

        return $clone;
    }

    public function withSuccessText(?string $successText): self
    {
        $clone = clone $this;
        $clone->successText = $successText;

        return $clone;
    }

    /**
     * @param array<string, mixed>|null $successLink
     */
    public function withSuccessLink(?array $successLink): self
    {
        $clone = clone $this;
        $clone->successLink = $successLink;

        return $clone;
    }

    public function withPaymentPendingTitle(?string $paymentPendingTitle): self
    {
        $clone = clone $this;
        $clone->paymentPendingTitle = $paymentPendingTitle;

        return $clone;
    }

    public function withPaymentPendingText(?string $paymentPendingText): self
    {
        $clone = clone $this;
        $clone->paymentPendingText = $paymentPendingText;

        return $clone;
    }

    public function withPaymentFailedTitle(?string $paymentFailedTitle): self
    {
        $clone = clone $this;
        $clone->paymentFailedTitle = $paymentFailedTitle;

        return $clone;
    }

    public function withPaymentFailedText(?string $paymentFailedText): self
    {
        $clone = clone $this;
        $clone->paymentFailedText = $paymentFailedText;

        return $clone;
    }
}
