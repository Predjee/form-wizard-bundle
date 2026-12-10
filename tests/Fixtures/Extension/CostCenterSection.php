<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Fixtures\Extension;

use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Tests\Fixtures\Extension\Entity\ExtendedForm;

/**
 * A host's own settings section for the extra form column, as documented in docs/developer/extending/own-data.md.
 */
final readonly class CostCenterSection implements FormSettingsSectionInterface
{
    #[\Override]
    public static function key(): string
    {
        return 'app.cost_center';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['costCenter'];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::SETTINGS;
    }

    #[\Override]
    public function position(): int
    {
        return 950;
    }

    #[\Override]
    public function isAvailable(): bool
    {
        return true;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('app.cost_center.title')->help('app.cost_center.help');
        $section->text('costCenter', 'app.cost_center.code')->colspan(6);
    }

    #[\Override]
    public function read(FormInterface $form): array
    {
        return [
            'costCenter' => $form instanceof ExtendedForm ? $form->getCostCenter() : null,
        ];
    }

    #[\Override]
    public function write(FormInterface $form, array $payload): void
    {
        if (! $form instanceof ExtendedForm || ! \array_key_exists('costCenter', $payload)) {
            return;
        }

        $costCenter = $payload['costCenter'];
        $form->setCostCenter(\is_string($costCenter) && $costCenter !== '' ? $costCenter : null);
    }
}
