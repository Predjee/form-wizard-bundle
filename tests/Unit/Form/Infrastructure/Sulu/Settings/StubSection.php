<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Infrastructure\Sulu\Settings;

use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * Shares its section name ("privacy") and a payload key ("title") with bundle sections, to test the clash checks.
 */
final readonly class StubSection implements FormSettingsSectionInterface
{
    public function __construct(
        private bool $available = true,
        private string $tab = FormSettingsTab::SETTINGS,
    ) {
    }

    #[\Override]
    public static function key(): string
    {
        return 'test.privacy';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['title'];
    }

    #[\Override]
    public function tab(): string
    {
        return $this->tab;
    }

    #[\Override]
    public function position(): int
    {
        return 100;
    }

    #[\Override]
    public function isAvailable(): bool
    {
        return $this->available;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('test.title');
        $section->text('title', 'test.label');
    }

    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        return [];
    }

    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
    }
}
