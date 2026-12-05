<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Commerce\Domain\Mail\StatusMailType;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Mail\StatusMail;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * The payment failed, payment reminder and refund mails on the payment tab, after the payment texts. They are stored in the
 * form's mail settings under their lifecycle mail key, so only the admin fields live here.
 *
 * @internal
 */
final readonly class PaymentMailsSection implements FormSettingsSectionInterface, FormSettingsSummaryInterface
{
    #[\Override]
    public static function key(): string
    {
        return 'commerce.payment_mails';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return [
            'failedMailEnabled', 'failedMailSubject', 'failedMailText',
            'reminderMailEnabled', 'reminderMailAfterHours', 'reminderMailSubject', 'reminderMailText',
            'refundedMailEnabled', 'refundedMailSubject', 'refundedMailText',
        ];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::PAYMENT;
    }

    #[\Override]
    public function position(): int
    {
        return 250;
    }

    #[\Override]
    public function isAvailable(): bool
    {
        return true;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('yiggle_form_wizard.form.email.section_payment')
            ->help('yiggle_form_wizard.form.email.section_payment_info')
            ->collapsed();

        $section->checkbox('failedMailEnabled', 'yiggle_form_wizard.form.email.payment_failed_mail');
        self::mailFields($section, 'failedMail');

        $section->checkbox('reminderMailEnabled', 'yiggle_form_wizard.form.email.payment_reminder_mail')->colspan(6);
        $section->number('reminderMailAfterHours', 'yiggle_form_wizard.form.email.payment_reminder_after')->colspan(6)
            ->visibleWhen('reminderMailEnabled');
        self::mailFields($section, 'reminderMail');

        $section->checkbox('refundedMailEnabled', 'yiggle_form_wizard.form.email.payment_refunded_mail');
        self::mailFields($section, 'refundedMail', 'yiggle_form_wizard.form.email.refund_text_info');
    }

    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        $failed = $form->getMailSettings()->getStatusMail(StatusMailType::PaymentFailed);
        $reminder = $form->getMailSettings()->getStatusMail(StatusMailType::PaymentReminder);
        $refunded = $form->getMailSettings()->getStatusMail(StatusMailType::PaymentRefunded);

        return [
            'failedMailEnabled' => $failed->enabled,
            'failedMailSubject' => $failed->subject,
            'failedMailText' => $failed->text,
            'reminderMailEnabled' => $reminder->enabled,
            'reminderMailAfterHours' => $reminder->afterHours,
            'reminderMailSubject' => $reminder->subject,
            'reminderMailText' => $reminder->text,
            'refundedMailEnabled' => $refunded->enabled,
            'refundedMailSubject' => $refunded->subject,
            'refundedMailText' => $refunded->text,
        ];
    }

    #[\Override]
    public function summary(WizardFormInterface $form): SettingsSummary
    {
        $failed = $form->getMailSettings()->getStatusMail(StatusMailType::PaymentFailed);
        $reminder = $form->getMailSettings()->getStatusMail(StatusMailType::PaymentReminder);
        $refunded = $form->getMailSettings()->getStatusMail(StatusMailType::PaymentRefunded);

        return new SettingsSummary('yiggle_form_wizard.form.email.section_payment_summary', [
            'failed' => $failed->enabled ? 'yes' : 'no',
            'reminder' => $reminder->enabled ? 'yes' : 'no',
            'hours' => $reminder->afterHours,
            'refunded' => $refunded->enabled ? 'yes' : 'no',
        ]);
    }

    /**
     * A missing flag or delay keeps what is stored; subject and text follow the payload, as the admin always
     * sends them.
     */
    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $settings = $form->getMailSettings();

        try {
            $settings = $settings
                ->withStatusMail(StatusMailType::PaymentFailed, self::statusMail(
                    $settings->getStatusMail(StatusMailType::PaymentFailed),
                    $payload,
                    'failedMail',
                ))
                ->withStatusMail(StatusMailType::PaymentReminder, self::statusMail(
                    $settings->getStatusMail(StatusMailType::PaymentReminder),
                    $payload,
                    'reminderMail',
                ))
                ->withStatusMail(StatusMailType::PaymentRefunded, self::statusMail(
                    $settings->getStatusMail(StatusMailType::PaymentRefunded),
                    $payload,
                    'refundedMail',
                ));
        } catch (\InvalidArgumentException $exception) {
            throw new InvalidWizardDefinition($exception->getMessage(), 0, $exception);
        }

        $form->setMailSettings($settings);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function statusMail(StatusMail $current, array $payload, string $prefix): StatusMail
    {
        $enabled = $payload[$prefix . 'Enabled'] ?? null;
        $subject = $payload[$prefix . 'Subject'] ?? null;
        $text = $payload[$prefix . 'Text'] ?? null;
        $afterHours = $payload[$prefix . 'AfterHours'] ?? null;

        return new StatusMail(
            \is_bool($enabled) ? $enabled : $current->enabled,
            \is_string($subject) && trim($subject) !== '' ? $subject : null,
            \is_string($text) && trim(strip_tags($text)) !== '' ? $text : null,
            \is_int($afterHours) ? $afterHours : $current->afterHours,
        );
    }

    private static function mailFields(SettingsSectionBuilder $section, string $prefix, string $textHelp = 'yiggle_form_wizard.form.email.status_text_info'): void
    {
        $section->field($prefix . 'Subject', 'fw_mail_subject', 'yiggle_form_wizard.form.email.status_subject')
            ->visibleWhen($prefix . 'Enabled')
            ->help('yiggle_form_wizard.form.email.status_subject_info');
        $section->field($prefix . 'Text', 'fw_mail_text', 'yiggle_form_wizard.form.email.status_text')
            ->visibleWhen($prefix . 'Enabled')
            ->help($textHelp);
    }
}
