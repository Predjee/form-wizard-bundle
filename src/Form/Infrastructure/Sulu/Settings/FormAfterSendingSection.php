<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Settings;

use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * What a visitor sees after sending: a thank-you text, a redirect or a summary.
 *
 * @internal
 */
final readonly class FormAfterSendingSection implements FormSettingsSectionInterface, FormSettingsSummaryInterface
{
    private const string SHOWS_THANK_YOU = 'redirectAfterSending != true';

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
        $section->title('yiggle_hive.form.settings.after_sending.title')
            ->help('yiggle_hive.form.settings.after_sending.info');
        $section->text('successTitle', 'yiggle_hive.form.success_title')->visibleIf(self::SHOWS_THANK_YOU);
        $section->richText('successText', 'yiggle_hive.form.success_text')->param('enable_all', true)->visibleIf(self::SHOWS_THANK_YOU);
        $section->switch('redirectAfterSending', 'yiggle_hive.form.switches.redirect_after_sending')->colspan(6);
        $section->link('successLink', 'yiggle_hive.form.success_link')->colspan(6)->visibleWhen('redirectAfterSending');
        $section->switch('showSummary', 'yiggle_hive.form.show_summary_final_step')->visibleIf(self::SHOWS_THANK_YOU);
    }

    /**
     * The redirect switch is derived from the stored link and never stored itself.
     */
    #[\Override]
    public function read(FormInterface $form): array
    {
        $messages = $form->getCompletionMessages();

        return [
            'successTitle' => $messages->getSuccessTitle(),
            'successText' => $messages->getSuccessText(),
            'redirectAfterSending' => $messages->sendsVisitorsAway(),
            'successLink' => $messages->getSuccessLink(),
            'showSummary' => $form->getShowSummary(),
        ];
    }

    #[\Override]
    public function write(FormInterface $form, array $payload): void
    {
        $values = new SettingsPayload($payload);
        $messages = $form->getCompletionMessages();
        $link = $values->has('successLink') ? $values->object('successLink') : $messages->getSuccessLink();
        if ($values->bool('redirectAfterSending') === true && self::isEmptyLink($link)) {
            $link = null;
        }

        $form->changeCompletionMessages($messages
            ->withSuccessTitle($values->stringOr('successTitle', $messages->getSuccessTitle()))
            ->withSuccessText($values->stringOr('successText', $messages->getSuccessText()))
            ->withSuccessLink($values->switched('redirectAfterSending', $link, 'successLink')));
        $form->showSummaryAfterSending($values->bool('showSummary') ?? $form->getShowSummary());
    }

    #[\Override]
    public function summary(FormInterface $form): SettingsSummary
    {
        return new SettingsSummary('yiggle_hive.form.settings.after_sending.summary', [
            'ending' => $form->getCompletionMessages()->sendsVisitorsAway() ? 'redirect' : 'message',
            'overview' => $form->getShowSummary() && ! $form->getCompletionMessages()->sendsVisitorsAway() ? 'yes' : 'no',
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
