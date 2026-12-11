<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Sulu\Settings;

use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * Whether editors follow up each submission and mark it as handled in the inbox.
 *
 * @internal
 */
final readonly class FollowUpSection implements FormSettingsSectionInterface
{
    private const string FOLLOW_UP = 'followUp';

    #[\Override]
    public static function key(): string
    {
        return 'submission.follow_up';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return [self::FOLLOW_UP];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::SETTINGS;
    }

    #[\Override]
    public function position(): int
    {
        return 350;
    }

    #[\Override]
    public function isAvailable(): bool
    {
        return true;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('yiggle_hive.submission.follow_up.title')
            ->help('yiggle_hive.submission.follow_up.info');
        $section->checkbox(self::FOLLOW_UP, 'yiggle_hive.submission.follow_up.label')
            ->help('yiggle_hive.submission.follow_up.hint');
    }

    #[\Override]
    public function read(FormInterface $form): array
    {
        return [
            self::FOLLOW_UP => $form->followsUpSubmissions(),
        ];
    }

    #[\Override]
    public function write(FormInterface $form, array $payload): void
    {
        $form->followUpSubmissions(new SettingsPayload($payload)->bool(self::FOLLOW_UP) ?? $form->followsUpSubmissions());
    }
}
