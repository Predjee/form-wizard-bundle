<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\FormWizardBundle\Form\Application\Mail\MailTemplateRegistry;
use Yiggle\FormWizardBundle\Form\Domain\Mail\MailBranding;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * Colour, logo and footer of the form's mails; the template choice only when a developer registered templates.
 *
 * @internal
 */
final readonly class MailBrandingSection implements FormSettingsSectionInterface, FormSettingsSummaryInterface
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
        return 400;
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
            ->title('yiggle_form_wizard.form.email.section_branding')
            ->help('yiggle_form_wizard.form.email.section_branding_info')
            ->collapsed();
        $section->color('mailBrandColor', 'yiggle_form_wizard.form.email.brand_color');
        $section->image('mailLogo', 'yiggle_form_wizard.form.email.logo');
        $section->textArea('mailFooterText', 'yiggle_form_wizard.form.email.footer_text');

        $choices = $this->templates->choices();
        if ($choices !== []) {
            $section->singleSelect('mailTemplate', 'yiggle_form_wizard.form.email.template')
                ->choices([
                    '' => 'yiggle_form_wizard.form.email.template_default',
                ] + $choices);
        }
    }

    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        $branding = $form->getMailSettings()->getMailBranding();

        return [
            'mailBrandColor' => $branding->brandColor,
            'mailLogo' => $branding->logoMediaId === null ? null : [
                'id' => $branding->logoMediaId,
            ],
            'mailFooterText' => $branding->footerText,
            'mailTemplate' => $branding->template,
        ];
    }

    #[\Override]
    public function summary(WizardFormInterface $form): SettingsSummary
    {
        $branding = $form->getMailSettings()->getMailBranding();
        $parts = [
            'logo' => $branding->logoMediaId !== null,
            'color' => $branding->brandColor !== null,
            'footer' => $branding->footerText !== null,
            'design' => $branding->template !== null,
        ];

        return new SettingsSummary('yiggle_form_wizard.form.email.section_branding_summary', [
            'changed' => \count(array_filter($parts)),
            ...array_map(static fn (bool $own): string => $own ? 'yes' : 'no', $parts),
        ]);
    }

    /**
     * A template that is no longer registered falls back to the default one.
     */
    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $values = new SettingsPayload($payload);
        $mail = $form->getMailSettings();
        $current = $mail->getMailBranding();
        $logo = $values->has('mailLogo') ? $values->object('mailLogo')['id'] ?? null : $current->logoMediaId;
        $template = $values->stringOr('mailTemplate', $current->template);

        $form->setMailSettings($mail->withMailBranding(new MailBranding(
            $values->stringOr('mailBrandColor', $current->brandColor),
            \is_int($logo) ? $logo : null,
            $values->stringOr('mailFooterText', $current->footerText),
            $this->templates->has($template) ? $template : null,
        )));
    }
}
