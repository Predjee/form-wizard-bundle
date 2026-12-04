<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\FormWizardBundle\Form\Domain\Mail\LifecycleMailTypeInterface;
use Yiggle\FormWizardBundle\Form\Domain\Mail\MailBranding;
use Yiggle\FormWizardBundle\Form\Domain\Mail\StatusMail;

/**
 * Everything about the mails a form sends: sender, receivers, subjects, texts, attachments, status mails and branding.
 *
 * @phpstan-type Receiver array{type: string, email: string, name?: string|null, receiverType?: string, conditions?: array<string, mixed>}
 * @phpstan-type TextBlock array{text: string, conditions?: array<string, mixed>}
 *
 * @internal
 */
#[ORM\Embeddable]
final class MailSettings
{
    #[ORM\Column(name: 'from_email', type: 'string', length: 255, nullable: true)]
    private ?string $fromEmail = null;

    #[ORM\Column(name: 'from_name', type: 'string', length: 255, nullable: true)]
    private ?string $fromName = null;

    /**
     * @var array<int, Receiver>|null
     */
    #[ORM\Column(name: 'receivers', type: 'json', nullable: true)]
    private ?array $receivers = null;

    #[ORM\Column(name: 'customer_email_to_field', type: 'string', length: 255, nullable: true)]
    private ?string $customerEmailToField = null;

    #[ORM\Column(name: 'subject', type: 'string', length: 255, nullable: true)]
    private ?string $subject = null;

    #[ORM\Column(name: 'customer_subject', type: 'string', length: 255, nullable: true)]
    private ?string $customerSubject = null;

    #[ORM\Column(name: 'mail_text_admin', type: 'text', nullable: true)]
    private ?string $mailTextAdmin = null;

    #[ORM\Column(name: 'mail_text_customer', type: 'text', nullable: true)]
    private ?string $mailTextCustomer = null;

    /**
     * @var list<TextBlock>|null
     */
    #[ORM\Column(name: 'customer_text_blocks', type: 'json', nullable: true)]
    private ?array $customerTextBlocks = null;

    #[ORM\Column(name: 'disable_admin_mails', type: 'boolean')]
    private bool $disableAdminMails = false;

    #[ORM\Column(name: 'disable_customer_mails', type: 'boolean')]
    private bool $disableCustomerMails = false;

    #[ORM\Column(name: 'include_form_copy_in_admin_mail', type: 'boolean', options: [
        'default' => true,
    ])]
    private bool $includeFormCopyInAdminMail = true;

    #[ORM\Column(name: 'include_form_copy_in_customer_mail', type: 'boolean')]
    private bool $includeFormCopyInCustomerMail = false;

    #[ORM\Column(name: 'include_receipt_in_admin_mail', type: 'boolean', options: [
        'default' => false,
    ])]
    private bool $includeReceiptInAdminMail = false;

    #[ORM\Column(name: 'include_receipt_in_customer_mail', type: 'boolean', options: [
        'default' => false,
    ])]
    private bool $includeReceiptInCustomerMail = false;

    /**
     * @var array<string, array<string, mixed>>|null
     */
    #[ORM\Column(name: 'status_mails', type: 'json', nullable: true)]
    private ?array $statusMails = null;

    /**
     * @var array<string, mixed>|null
     */
    #[ORM\Column(name: 'mail_branding', type: 'json', nullable: true)]
    private ?array $mailBranding = null;

    public function getFromEmail(): ?string
    {
        return $this->fromEmail;
    }

    public function getFromName(): ?string
    {
        return $this->fromName;
    }

    /**
     * @return array<int, Receiver>
     */
    public function getReceivers(): array
    {
        return $this->receivers ?? [];
    }

    public function getCustomerEmailToField(): ?string
    {
        return $this->customerEmailToField;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }

    public function getCustomerSubject(): ?string
    {
        return $this->customerSubject;
    }

    public function getMailTextAdmin(): ?string
    {
        return $this->mailTextAdmin;
    }

    public function getMailTextCustomer(): ?string
    {
        return $this->mailTextCustomer;
    }

    /**
     * @return list<TextBlock>
     */
    public function getCustomerTextBlocks(): array
    {
        return $this->customerTextBlocks ?? [];
    }

    public function isDisableAdminMails(): bool
    {
        return $this->disableAdminMails;
    }

    public function isDisableCustomerMails(): bool
    {
        return $this->disableCustomerMails;
    }

    public function isIncludeFormCopyInAdminMail(): bool
    {
        return $this->includeFormCopyInAdminMail;
    }

    public function isIncludeFormCopyInCustomerMail(): bool
    {
        return $this->includeFormCopyInCustomerMail;
    }

    public function isIncludeReceiptInAdminMail(): bool
    {
        return $this->includeReceiptInAdminMail;
    }

    public function isIncludeReceiptInCustomerMail(): bool
    {
        return $this->includeReceiptInCustomerMail;
    }

    public function getStatusMail(LifecycleMailTypeInterface $type): StatusMail
    {
        return StatusMail::fromArray($this->statusMails[$type->key()] ?? []);
    }

    public function getMailBranding(): MailBranding
    {
        return MailBranding::fromArray($this->mailBranding ?? []);
    }

    /**
     * Stored lower-cased and trimmed.
     */
    public function withFromEmail(?string $fromEmail): self
    {
        $clone = clone $this;
        $clone->fromEmail = $fromEmail !== null ? strtolower(trim($fromEmail)) : null;

        return $clone;
    }

    public function withFromName(?string $fromName): self
    {
        $clone = clone $this;
        $clone->fromName = $fromName;

        return $clone;
    }

    /**
     * @param array<int, Receiver>|null $receivers
     */
    public function withReceivers(?array $receivers): self
    {
        $clone = clone $this;
        $clone->receivers = $receivers;

        return $clone;
    }

    public function withCustomerEmailToField(?string $customerEmailToField): self
    {
        $clone = clone $this;
        $clone->customerEmailToField = $customerEmailToField;

        return $clone;
    }

    public function withSubject(?string $subject): self
    {
        $clone = clone $this;
        $clone->subject = $subject;

        return $clone;
    }

    public function withCustomerSubject(?string $customerSubject): self
    {
        $clone = clone $this;
        $clone->customerSubject = $customerSubject;

        return $clone;
    }

    public function withMailTextAdmin(?string $mailTextAdmin): self
    {
        $clone = clone $this;
        $clone->mailTextAdmin = $mailTextAdmin;

        return $clone;
    }

    public function withMailTextCustomer(?string $mailTextCustomer): self
    {
        $clone = clone $this;
        $clone->mailTextCustomer = $mailTextCustomer;

        return $clone;
    }

    /**
     * @param list<TextBlock> $customerTextBlocks
     */
    public function withCustomerTextBlocks(array $customerTextBlocks): self
    {
        $clone = clone $this;
        $clone->customerTextBlocks = $customerTextBlocks === [] ? null : $customerTextBlocks;

        return $clone;
    }

    public function withDisableAdminMails(bool $disableAdminMails): self
    {
        $clone = clone $this;
        $clone->disableAdminMails = $disableAdminMails;

        return $clone;
    }

    public function withDisableCustomerMails(bool $disableCustomerMails): self
    {
        $clone = clone $this;
        $clone->disableCustomerMails = $disableCustomerMails;

        return $clone;
    }

    public function withIncludeFormCopyInAdminMail(bool $includeFormCopyInAdminMail): self
    {
        $clone = clone $this;
        $clone->includeFormCopyInAdminMail = $includeFormCopyInAdminMail;

        return $clone;
    }

    public function withIncludeFormCopyInCustomerMail(bool $includeFormCopyInCustomerMail): self
    {
        $clone = clone $this;
        $clone->includeFormCopyInCustomerMail = $includeFormCopyInCustomerMail;

        return $clone;
    }

    public function withIncludeReceiptInAdminMail(bool $includeReceiptInAdminMail): self
    {
        $clone = clone $this;
        $clone->includeReceiptInAdminMail = $includeReceiptInAdminMail;

        return $clone;
    }

    public function withIncludeReceiptInCustomerMail(bool $includeReceiptInCustomerMail): self
    {
        $clone = clone $this;
        $clone->includeReceiptInCustomerMail = $includeReceiptInCustomerMail;

        return $clone;
    }

    public function withStatusMail(LifecycleMailTypeInterface $type, StatusMail $mail): self
    {
        $clone = clone $this;
        $clone->statusMails = [
            ...$this->statusMails ?? [],
            $type->key() => $mail->toArray(),
        ];

        return $clone;
    }

    /**
     * Unset values are not stored, so an all-default branding clears the column.
     */
    public function withMailBranding(MailBranding $branding): self
    {
        $data = array_filter($branding->toArray(), static fn (mixed $value): bool => $value !== null);

        $clone = clone $this;
        $clone->mailBranding = $data === [] ? null : $data;

        return $clone;
    }
}
