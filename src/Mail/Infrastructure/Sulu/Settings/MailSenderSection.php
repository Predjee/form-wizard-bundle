<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * Who the form's mails come from.
 *
 * @internal
 */
final readonly class MailSenderSection implements FormSettingsSectionInterface, FormSettingsSummaryInterface
{
    #[\Override]
    public static function key(): string
    {
        return 'mail.sender';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['fromEmail', 'fromName'];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::EMAILS;
    }

    #[\Override]
    public function position(): int
    {
        return 300;
    }

    #[\Override]
    public function isAvailable(): bool
    {
        return true;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->colspan(6)
            ->title('yiggle_form_wizard.form.email.section_sender')
            ->help('yiggle_form_wizard.form.email.section_sender_info')
            ->collapsed();
        $section->email('fromEmail', 'yiggle_form_wizard.form.email.from_email')->colspan(6);
        $section->text('fromName', 'yiggle_form_wizard.form.email.from_name')->colspan(6);
    }

    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        return [
            'fromEmail' => $form->getMailSettings()->getFromEmail(),
            'fromName' => $form->getMailSettings()->getFromName(),
        ];
    }

    #[\Override]
    public function summary(WizardFormInterface $form): SettingsSummary
    {
        $mail = $form->getMailSettings();
        $email = trim($mail->getFromEmail() ?? '');
        $name = trim($mail->getFromName() ?? '');

        return new SettingsSummary('yiggle_form_wizard.form.email.section_sender_summary', [
            'sender' => $email === '' ? 'standard' : 'own',
            'address' => $name === '' ? $email : \sprintf('%s (%s)', $name, $email),
        ]);
    }

    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $values = new SettingsPayload($payload);
        $mail = $form->getMailSettings();

        $form->setMailSettings($mail
            ->withFromEmail($values->stringOr('fromEmail', $mail->getFromEmail()))
            ->withFromName($values->stringOr('fromName', $mail->getFromName())));
    }
}
