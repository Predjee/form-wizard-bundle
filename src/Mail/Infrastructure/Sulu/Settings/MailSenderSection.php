<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsMapperSection;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;

/**
 * Who the form's mails come from.
 *
 * @internal
 */
final readonly class MailSenderSection extends FormSettingsMapperSection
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
        return 100;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('yiggle_form_wizard.form.email.section_sender');
        $section->email('fromEmail', 'yiggle_form_wizard.form.email.from_email')->colspan(6);
        $section->text('fromName', 'yiggle_form_wizard.form.email.from_name')->colspan(6);
    }
}
