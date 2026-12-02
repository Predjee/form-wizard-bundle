<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsMapperSection;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Mail\MailTemplateRegistry;

/**
 * Colour, logo and footer of the form's mails; the template choice only when a developer registered templates.
 *
 * @internal
 */
final readonly class MailBrandingSection extends FormSettingsMapperSection
{
    public function __construct(
        private MailTemplateRegistry $templates,
    ) {
    }

    #[\Override]
    public static function key(): string
    {
        return 'mail.branding';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['mailBrandColor', 'mailLogo', 'mailFooterText', 'mailTemplate'];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::EMAILS;
    }

    #[\Override]
    public function position(): int
    {
        return 200;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('yiggle_form_wizard.form.email.section_branding')
            ->help('yiggle_form_wizard.form.email.section_branding_info');
        $section->color('mailBrandColor', 'yiggle_form_wizard.form.email.brand_color')->colspan(4);
        $section->image('mailLogo', 'yiggle_form_wizard.form.email.logo')->colspan(8);
        $section->textArea('mailFooterText', 'yiggle_form_wizard.form.email.footer_text');

        $choices = $this->templates->choices();
        if ($choices !== []) {
            $section->singleSelect('mailTemplate', 'yiggle_form_wizard.form.email.template')->colspan(6)
                ->choices([
                    '' => 'yiggle_form_wizard.form.email.template_default',
                ] + $choices);
        }
    }
}
