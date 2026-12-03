<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Infrastructure\Symfony;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\BodyRendererInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Locale\FormLocale;
use Yiggle\FormWizardBundle\Form\Domain\Mail\LifecycleMailTypeInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Mail\Application\Composition\ComposedMail;
use Yiggle\FormWizardBundle\Mail\Application\Composition\MailConditions;
use Yiggle\FormWizardBundle\Mail\Application\Composition\SubmissionMailComposer;
use Yiggle\FormWizardBundle\Mail\Application\Port\ConfirmationMailerInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\CustomerMailerInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\StatusMailerInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\SubmissionMailerInterface;
use Yiggle\FormWizardBundle\Mail\Application\Recipient\CustomerRecipientResolver;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Upload\Application\Storage\WizardFileStorageInterface;

/**
 * Sends composed submission mails through Symfony Mailer: adds receivers, attaches files.
 * Composes and renders every mail in the form's locale (ADR 001), also when Mailer itself is asynchronous.
 *
 * @internal
 */
final readonly class SubmissionMailer implements SubmissionMailerInterface, ConfirmationMailerInterface, StatusMailerInterface, CustomerMailerInterface
{
    public function __construct(
        private MailerInterface $mailer,
        private SubmissionMailComposer $composer,
        private CustomerRecipientResolver $customers,
        private MailConditions $conditions,
        private TranslatorInterface $translator,
        private FormLocale $locale,
        private ?WizardFileStorageInterface $files = null,
        private ?BodyRendererInterface $renderer = null,
    ) {
    }

    #[\Override]
    public function sendSubmissionMails(WizardFormInterface $wizard, WizardSubmissionInterface $submission): void
    {
        $this->locale->run($wizard, function () use ($wizard, $submission): void {
            $this->adminMail($wizard, $submission);
            $this->customerConfirmation($wizard, $submission);
        });
    }

    #[\Override]
    public function sendAdminMail(WizardSubmissionInterface $submission): void
    {
        $wizard = $submission->getForm();
        $this->locale->run($wizard, fn () => $this->adminMail($wizard, $submission));
    }

    #[\Override]
    public function sendCustomerConfirmation(WizardSubmissionInterface $submission): void
    {
        $wizard = $submission->getForm();
        $this->locale->run($wizard, fn () => $this->customerConfirmation($wizard, $submission));
    }

    #[\Override]
    public function customerAddress(WizardSubmissionInterface $submission): ?string
    {
        return $this->customers->address($submission->getForm(), $submission);
    }

    #[\Override]
    public function sendStatusMail(WizardSubmissionInterface $submission, LifecycleMailTypeInterface $type): bool
    {
        return $this->locale->run($submission->getForm(), fn (): bool => $this->statusMail($submission, $type));
    }

    #[\Override]
    public function sendTestMails(WizardSubmissionInterface $sample, string $to): int
    {
        return $this->locale->run($sample->getForm(), fn (): int => $this->testMails($sample, $to));
    }

    #[\Override]
    public function sendCustomerMail(WizardSubmissionInterface $submission): bool
    {
        return $this->locale->run($submission->getForm(), fn (): bool => $this->mailCustomer($submission->getForm(), $submission));
    }

    private function statusMail(WizardSubmissionInterface $submission, LifecycleMailTypeInterface $type): bool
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

    private function testMails(WizardSubmissionInterface $sample, string $to): int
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

    private function adminMail(WizardFormInterface $wizard, WizardSubmissionInterface $submission): void
    {
        if ($wizard->getMailSettings()->isDisableAdminMails()) {
            return;
        }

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

    private function customerConfirmation(WizardFormInterface $wizard, WizardSubmissionInterface $submission): void
    {
        if (! $wizard->getMailSettings()->isDisableCustomerMails() && $this->customers->mayMail($wizard, $submission)) {
            $this->mailCustomer($wizard, $submission);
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
        $this->renderer?->render($email);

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
