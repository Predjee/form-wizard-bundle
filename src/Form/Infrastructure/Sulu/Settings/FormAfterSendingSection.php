<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * What a visitor sees after sending: a thank-you text, a redirect or a summary.
 *
 * @internal
 */
final readonly class FormAfterSendingSection implements FormSettingsSectionInterface, FormSettingsSummaryInterface
{
    #[\Override]
    public static function key(): string
    {
        return 'form.after_sending';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['successTitle', 'successText', 'redirectAfterSending', 'successLink', 'showSummary'];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::SETTINGS;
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
        $section->title('yiggle_form_wizard.form.settings.after_sending.title')
            ->help('yiggle_form_wizard.form.settings.after_sending.info');
        $section->text('successTitle', 'yiggle_form_wizard.form.success_title');
        $section->richText('successText', 'yiggle_form_wizard.form.success_text')->param('enable_all', true);
        $section->switch('redirectAfterSending', 'yiggle_form_wizard.form.switches.redirect_after_sending')->colspan(6);
        $section->link('successLink', 'yiggle_form_wizard.form.success_link')->colspan(6)->visibleWhen('redirectAfterSending');
        $section->checkbox('showSummary', 'yiggle_form_wizard.form.show_summary_final_step');
    }

    /**
     * The redirect switch (ADR 015) is derived from the stored link and never stored itself.
     */
    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        $messages = $form->getCompletionMessages();

        return [
            'successTitle' => $messages->getSuccessTitle(),
            'successText' => $messages->getSuccessText(),
            'redirectAfterSending' => ! self::isEmptyLink($messages->getSuccessLink()),
            'successLink' => $messages->getSuccessLink(),
            'showSummary' => $form->getShowSummary(),
        ];
    }

    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $values = new SettingsPayload($payload);
        $messages = $form->getCompletionMessages();
        $link = $values->has('successLink') ? $values->object('successLink') : $messages->getSuccessLink();
        if ($values->bool('redirectAfterSending') === true && self::isEmptyLink($link)) {
            $link = null;
        }

        $form->setCompletionMessages($messages
            ->withSuccessTitle($values->stringOr('successTitle', $messages->getSuccessTitle()))
            ->withSuccessText($values->stringOr('successText', $messages->getSuccessText()))
            ->withSuccessLink($values->switched('redirectAfterSending', $link, 'successLink')));
        $form->setShowSummary($values->bool('showSummary') ?? $form->getShowSummary());
    }

    #[\Override]
    public function summary(WizardFormInterface $form): SettingsSummary
    {
        return new SettingsSummary('yiggle_form_wizard.form.settings.after_sending.summary', [
            'ending' => self::isEmptyLink($form->getCompletionMessages()->getSuccessLink()) ? 'message' : 'redirect',
            'overview' => $form->getShowSummary() ? 'yes' : 'no',
        ]);
    }

    /**
     * @param array<string, mixed>|null $link
     */
    private static function isEmptyLink(?array $link): bool
    {
        return $link === null || array_filter($link, static fn (mixed $value): bool => $value !== null && $value !== '') === [];
    }
}
