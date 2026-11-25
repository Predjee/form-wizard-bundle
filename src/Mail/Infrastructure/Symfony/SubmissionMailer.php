<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Infrastructure\Symfony;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Mail\LifecycleMailTypeInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Mail\Application\Composition\ComposedMail;
use Yiggle\FormWizardBundle\Mail\Application\Composition\MailConditions;
use Yiggle\FormWizardBundle\Mail\Application\Composition\SubmissionMailComposer;
use Yiggle\FormWizardBundle\Mail\Application\Port\CustomerMailerInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\StatusMailerInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\SubmissionMailerInterface;
use Yiggle\FormWizardBundle\Mail\Application\Recipient\CustomerRecipientResolver;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Upload\Application\Storage\WizardFileStorageInterface;

/**
 * Sends composed submission mails through Symfony Mailer: adds receivers, attaches files.
 *
 * @internal
 */
final readonly class SubmissionMailer implements SubmissionMailerInterface, StatusMailerInterface, CustomerMailerInterface
{
    public function __construct(
        private MailerInterface $mailer,
        private SubmissionMailComposer $composer,
        private CustomerRecipientResolver $customers,
        private MailConditions $conditions,
        private TranslatorInterface $translator,
        private ?WizardFileStorageInterface $files = null,
    ) {
    }

    #[\Override]
    public function sendSubmissionMails(WizardFormInterface $wizard, WizardSubmissionInterface $submission): void
    {
        if (! $wizard->getMailSettings()->isDisableAdminMails()) {
            $this->sendAdminMail($wizard, $submission);
        }

        if (! $wizard->getMailSettings()->isDisableCustomerMails() && $this->customers->mayMail($wizard, $submission)) {
            $this->mailCustomer($wizard, $submission);
        }
    }

    #[\Override]
    public function customerAddress(WizardSubmissionInterface $submission): ?string
    {
        return $this->customers->address($submission->getForm(), $submission);
    }

    #[\Override]
    public function sendStatusMail(WizardSubmissionInterface $submission, LifecycleMailTypeInterface $type): bool
    {
        $wizard = $submission->getForm();
        $customerEmail = $this->customers->address($wizard, $submission);
        if ($customerEmail === null) {
            return false;
        }

        $settings = $wizard->getMailSettings()->getStatusMail($type);
        $defaults = 'yiggle_form_wizard.commerce.status_mail.' . $type->key();
        $mail = $this->composer->compose($wizard, $submission, false, [
            'subject' => $settings->subject ?? $this->translator->trans($defaults . '.subject', [], 'yiggle_form_wizard'),
            'text' => $settings->text ?? '<p>' . htmlspecialchars($this->translator->trans($defaults . '.text', [
                '%form%' => $wizard->getTitle(),
            ], 'yiggle_form_wizard')) . '</p>',
        ]);
        if ($mail === null) {
            return false;
        }

        $this->mailer->send($this->email($mail, $submission)->to($customerEmail));

        return true;
    }

    #[\Override]
    public function sendTestMails(WizardSubmissionInterface $sample, string $to): int
    {
        $wizard = $sample->getForm();
        $sent = 0;
        foreach ([true, false] as $isAdmin) {
            $mail = $this->composer->compose($wizard, $sample, $isAdmin);
            if ($mail === null) {
                continue;
            }

            $email = $this->email($mail, $sample);
            $email->to($to)->subject('[Test] ' . $email->getSubject());
            $this->mailer->send($email);
            ++$sent;
        }

        return $sent;
    }

    #[\Override]
    public function sendCustomerMail(WizardSubmissionInterface $submission): bool
    {
        return $this->mailCustomer($submission->getForm(), $submission);
    }

    private function sendAdminMail(WizardFormInterface $wizard, WizardSubmissionInterface $submission): void
    {
        $mail = $this->composer->compose($wizard, $submission, true);
        if ($mail === null) {
            return;
        }

        $email = $this->email($mail, $submission);
        $customerEmail = $this->customers->address($wizard, $submission);
        if ($customerEmail !== null) {
            $email->replyTo($customerEmail);
        }

        $visibleData = $this->conditions->visibleData($wizard, $submission);
        $hasReceiver = false;
        foreach ($wizard->getMailSettings()->getReceivers() as $receiver) {
            $emailAddress = $receiver['email'] ?? null;
            if (! \is_string($emailAddress) || ! filter_var($emailAddress, \FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            if (! $this->conditions->meets($receiver['conditions'] ?? null, $visibleData)) {
                continue;
            }

            $address = new Address($emailAddress, (string) ($receiver['name'] ?? ''));
            match ($receiver['receiverType'] ?? 'to') {
                'cc' => $email->addCc($address),
                'bcc' => $email->addBcc($address),
                default => $email->addTo($address),
            };
            $hasReceiver = true;
        }

        if ($hasReceiver) {
            $this->mailer->send($email);
        }
    }

    private function mailCustomer(WizardFormInterface $wizard, WizardSubmissionInterface $submission): bool
    {
        $customerEmail = $this->customers->address($wizard, $submission);
        if ($customerEmail === null) {
            return false;
        }

        $mail = $this->composer->compose($wizard, $submission, false);
        if ($mail === null) {
            return false;
        }

        $this->mailer->send($this->email($mail, $submission)->to($customerEmail));

        return true;
    }

    private function email(ComposedMail $mail, WizardSubmissionInterface $submission): TemplatedEmail
    {
        $email = new TemplatedEmail()
            ->from(new Address($mail->fromEmail, $mail->fromName))
            ->subject($mail->subject)
            ->htmlTemplate($mail->htmlTemplate)
            ->textTemplate($mail->textTemplate)
            ->context($mail->context);

        if ($this->files === null) {
            return $email;
        }

        foreach ($mail->attachments as $file) {
            $stream = $this->files->readStream($submission->getUuid(), $file->id);
            if (\is_resource($stream)) {
                $email->attach($stream, $file->name, $file->mimeType);
            }
        }

        return $email;
    }
}
