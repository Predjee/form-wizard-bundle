<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings;

use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\Hive\Form\Domain\Mail\RegistrationMailType;
use Yiggle\Hive\Form\Domain\Mail\StatusMail;
use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * The mail to the person whose registration an editor cancels, stored in the form's mail settings under its
 * lifecycle mail key.
 *
 * @internal
 */
final readonly class CancellationMailSection implements FormSettingsSectionInterface, FormSettingsSummaryInterface
{
    private const string ENABLED = 'cancelledMailEnabled';

    private const string SUBJECT = 'cancelledMailSubject';

    private const string TEXT = 'cancelledMailText';

    #[\Override]
    public static function key(): string
    {
        return 'mail.cancellation_mail';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return [self::ENABLED, self::SUBJECT, self::TEXT];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::EMAILS;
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
        $section->title('yiggle_hive.form.email.section_cancellation')
            ->help('yiggle_hive.form.email.section_cancellation_info');

        $section->checkbox(self::ENABLED, 'yiggle_hive.form.email.cancelled_mail');
        $section->field(self::SUBJECT, 'hive_mail_subject', 'yiggle_hive.form.email.status_subject')
            ->visibleIf(self::ENABLED . ' == true')
            ->help('yiggle_hive.form.email.status_subject_info');
        $section->field(self::TEXT, 'hive_mail_text', 'yiggle_hive.form.email.status_text')
            ->visibleIf(self::ENABLED . ' == true')
            ->help('yiggle_hive.form.email.cancelled_text_info');
    }

    #[\Override]
    public function read(FormInterface $form): array
    {
        $mail = $form->getMailSettings()->getStatusMail(RegistrationMailType::RegistrationCancelled);

        return [
            self::ENABLED => $mail->enabled,
            self::SUBJECT => $mail->subject,
            self::TEXT => $mail->text,
        ];
    }

    #[\Override]
    public function summary(FormInterface $form): SettingsSummary
    {
        return new SettingsSummary('yiggle_hive.form.email.section_cancellation_summary', [
            'enabled' => $form->getMailSettings()->getStatusMail(RegistrationMailType::RegistrationCancelled)->enabled ? 'yes' : 'no',
        ]);
    }

    /**
     * A missing flag keeps what is stored; subject and text follow the payload, as the admin always sends them.
     */
    #[\Override]
    public function write(FormInterface $form, array $payload): void
    {
        $settings = $form->getMailSettings();
        $current = $settings->getStatusMail(RegistrationMailType::RegistrationCancelled);
        $enabled = $payload[self::ENABLED] ?? null;
        $subject = $payload[self::SUBJECT] ?? null;
        $text = $payload[self::TEXT] ?? null;

        $form->changeMailSettings($settings->withStatusMail(RegistrationMailType::RegistrationCancelled, new StatusMail(
            \is_bool($enabled) ? $enabled : $current->enabled,
            \is_string($subject) && trim($subject) !== '' ? $subject : null,
            \is_string($text) && trim(strip_tags($text)) !== '' ? $text : null,
            $current->afterHours,
        )));
    }
}
