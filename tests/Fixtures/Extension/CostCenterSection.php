<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Fixtures\Extension;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\Entity\ExtendedWizardForm;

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
    public function read(WizardFormInterface $form): array
    {
        return [
            'costCenter' => $form instanceof ExtendedWizardForm ? $form->getCostCenter() : null,
        ];
    }

    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        if (! $form instanceof ExtendedWizardForm || ! \array_key_exists('costCenter', $payload)) {
            return;
        }

        $costCenter = $payload['costCenter'];
        $form->setCostCenter(\is_string($costCenter) && $costCenter !== '' ? $costCenter : null);
    }
}
