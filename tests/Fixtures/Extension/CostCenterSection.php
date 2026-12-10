<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Fixtures\Extension;

use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * A host's own settings section for data it keeps next to a form, keyed by the form's uuid, as documented in
 * docs/developer/extending/own-data.md.
 */
final readonly class CostCenterSection implements FormSettingsSectionInterface
{
    public function __construct(
        private CostCenters $costCenters = new CostCenters(),
    ) {
    }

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
            'costCenter' => $this->costCenters->of($form->getUuid()),
        ];
    }

    #[\Override]
    public function write(FormInterface $form, array $payload): void
    {
        if (! \array_key_exists('costCenter', $payload)) {
            return;
        }

        $costCenter = $payload['costCenter'];
        $this->costCenters->set($form->getUuid(), \is_string($costCenter) && $costCenter !== '' ? $costCenter : null);
    }
}
