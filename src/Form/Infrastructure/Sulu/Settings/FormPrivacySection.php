<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * How long submissions are kept and whether the form asks for a captcha.
 *
 * @internal
 */
final readonly class FormPrivacySection implements FormSettingsSectionInterface, FormSettingsSummaryInterface
{
    private const string DEFAULT_RETENTION = 'default';

    public function __construct(
        #[Autowire(param: 'yiggle_form_wizard.retention.months')]
        private ?int $siteRetentionMonths = null,
    ) {
    }

    #[\Override]
    public static function key(): string
    {
        return 'form.privacy';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['retentionMonths', 'captchaEnabled'];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::SETTINGS;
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
        $section->colspan(6)->title('yiggle_form_wizard.form.settings.privacy.title')
            ->help('yiggle_form_wizard.form.settings.privacy.info')
            ->collapsed();
        $section->singleSelect('retentionMonths', 'yiggle_form_wizard.submission.retention.title')
            ->help('yiggle_form_wizard.submission.retention.info')
            ->defaultValue(12)
            ->choices([
                self::DEFAULT_RETENTION => 'yiggle_form_wizard.submission.retention.default',
                3 => 'yiggle_form_wizard.submission.retention.m3',
                6 => 'yiggle_form_wizard.submission.retention.m6',
                12 => 'yiggle_form_wizard.submission.retention.m12',
                24 => 'yiggle_form_wizard.submission.retention.m24',
                0 => 'yiggle_form_wizard.submission.retention.forever',
            ]);
        $section->checkbox('captchaEnabled', 'yiggle_form_wizard.form.captcha')
            ->help('yiggle_form_wizard.form.captcha_info');
    }

    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        return [
            'retentionMonths' => $form->getRetentionMonths() === null ? self::DEFAULT_RETENTION : (string) $form->getRetentionMonths(),
            'captchaEnabled' => $form->isCaptchaEnabled(),
        ];
    }

    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $values = new SettingsPayload($payload);
        $form->setRetentionMonths($this->retentionMonths($values->intOrString('retentionMonths'), $form->getRetentionMonths()));
        $form->setCaptchaEnabled($values->bool('captchaEnabled') ?? $form->isCaptchaEnabled());
    }

    #[\Override]
    public function summary(WizardFormInterface $form): SettingsSummary
    {
        // Without a site-wide period, "default" never deletes anything on its own.
        $months = $form->getRetentionMonths() ?? $this->siteRetentionMonths ?? 0;

        return new SettingsSummary('yiggle_form_wizard.form.settings.privacy.summary', [
            'retention' => $months === 0 ? 'forever' : 'months',
            'months' => $months,
            'captcha' => $form->isCaptchaEnabled() ? 'on' : 'off',
        ]);
    }

    /**
     * "default" follows `yiggle_form_wizard.retention.months`, "0" keeps submissions forever.
     */
    private function retentionMonths(int|string|null $choice, ?int $current): ?int
    {
        return match (true) {
            $choice === null => $current,
            $choice === self::DEFAULT_RETENTION => null,
            is_numeric($choice) && \in_array((int) $choice, WizardFormInterface::RETENTION_CHOICES, true) => (int) $choice,
            default => $current,
        };
    }
}
