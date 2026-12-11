<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Infrastructure\Mail\Symfony;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\BodyRendererInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Locale\FormLocale;
use Yiggle\Hive\Form\Domain\Mail\LifecycleMailTypeInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Notification\Application\Mail\Composition\ComposedMail;
use Yiggle\Hive\Notification\Application\Mail\Composition\MailConditions;
use Yiggle\Hive\Notification\Application\Mail\Composition\SubmissionMailComposer;
use Yiggle\Hive\Notification\Application\Mail\Port\ConfirmationMailerInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\CustomerMailerInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\StatusMailerInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\SubmissionMailerInterface;
use Yiggle\Hive\Notification\Application\Mail\Recipient\CustomerRecipientResolver;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Upload\Application\Storage\FileStorageInterface;

/**
 * Sends composed submission mails through Symfony Mailer: adds receivers, attaches files.
 * Composes and renders every mail in the form's locale, also when Mailer itself is asynchronous.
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
        private ?FileStorageInterface $files = null,
        private ?BodyRendererInterface $renderer = null,
    ) {
    }

    #[\Override]
    public function sendSubmissionMails(FormInterface $form, SubmissionInterface $submission): void
    {
        $this->locale->run($form, function () use ($form, $submission): void {
            $this->adminMail($form, $submission);
            $this->customerConfirmation($form, $submission);
        });
    }

    #[\Override]
    public function sendAdminMail(SubmissionInterface $submission): void
    {
        $form = $submission->getForm();
        $this->locale->run($form, fn () => $this->adminMail($form, $submission));
    }

    #[\Override]
    public function sendCustomerConfirmation(SubmissionInterface $submission): void
    {
        $form = $submission->getForm();
        $this->locale->run($form, fn () => $this->customerConfirmation($form, $submission));
    }

    #[\Override]
    public function customerAddress(SubmissionInterface $submission): ?string
    {
        return $this->customers->address($submission->getForm(), $submission);
    }

    #[\Override]
    public function sendStatusMail(SubmissionInterface $submission, LifecycleMailTypeInterface $type): bool
    {
        return $this->locale->run($submission->getForm(), fn (): bool => $this->statusMail($submission, $type));
    }

    #[\Override]
    public function sendTestMails(SubmissionInterface $sample, string $to): int
    {
        return $this->locale->run($sample->getForm(), fn (): int => $this->testMails($sample, $to));
    }

    #[\Override]
    public function sendCustomerMail(SubmissionInterface $submission): bool
    {
        return $this->locale->run($submission->getForm(), fn (): bool => $this->mailCustomer($submission->getForm(), $submission));
    }

    private function statusMail(SubmissionInterface $submission, LifecycleMailTypeInterface $type): bool
    {
        $form = $submission->getForm();
        $customerEmail = $this->customers->address($form, $submission);
        if ($customerEmail === null) {
            return false;
        }

        $settings = $form->getMailSettings()->getStatusMail($type);
        $defaults = 'yiggle_hive.commerce.status_mail.' . $type->key();
        $mail = $this->composer->compose($form, $submission, false, [
            'subject' => $settings->subject ?? $this->translator->trans($defaults . '.subject', [], 'yiggle_hive'),
            'text' => $settings->text ?? '<p>' . htmlspecialchars($this->translator->trans($defaults . '.text', [
                '%form%' => $form->getTitle(),
            ], 'yiggle_hive')) . '</p>',
        ]);
        if ($mail === null) {
            return false;
        }

        $this->mailer->send($this->email($mail, $submission)->to($customerEmail));

        return true;
    }

    private function testMails(SubmissionInterface $sample, string $to): int
    {
        $form = $sample->getForm();
        $sent = 0;
        foreach ([true, false] as $isAdmin) {
            $mail = $this->composer->compose($form, $sample, $isAdmin);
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

    private function adminMail(FormInterface $form, SubmissionInterface $submission): void
    {
        if ($form->getMailSettings()->isDisableAdminMails()) {
            return;
        }

        $mail = $this->composer->compose($form, $submission, true);
        if ($mail === null) {
            return;
        }

        $email = $this->email($mail, $submission);
        $customerEmail = $this->customers->address($form, $submission);
        if ($customerEmail !== null) {
            $email->replyTo($customerEmail);
        }

        $visibleData = $this->conditions->visibleData($form, $submission);
        $hasReceiver = false;
        foreach ($form->getMailSettings()->getReceivers() as $receiver) {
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

    private function customerConfirmation(FormInterface $form, SubmissionInterface $submission): void
    {
        if (! $form->getMailSettings()->isDisableCustomerMails() && $this->customers->mayMail($form, $submission)) {
            $this->mailCustomer($form, $submission);
        }
    }

    private function mailCustomer(FormInterface $form, SubmissionInterface $submission): bool
    {
        $customerEmail = $this->customers->address($form, $submission);
        if ($customerEmail === null) {
            return false;
        }

        $mail = $this->composer->compose($form, $submission, false);
        if ($mail === null) {
            return false;
        }

        $this->mailer->send($this->email($mail, $submission)->to($customerEmail));

        return true;
    }

    private function email(ComposedMail $mail, SubmissionInterface $submission): TemplatedEmail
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
