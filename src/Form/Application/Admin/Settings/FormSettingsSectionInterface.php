<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Settings;

use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * One section on a form settings tab: its fields, when it exists and how its values are stored (ADR 016).
 * The bundle builds every settings tab from these; replace or remove a bundle section by decorating its service.
 * Services implementing it are tagged automatically when autoconfigured.
 *
 * @api
 */
interface FormSettingsSectionInterface
{
    public const string TAG = 'yiggle_form_wizard.admin.settings_section';

    /**
     * Unique id, prefixed by its owner (`form.privacy`, `app.cost_center`). The part after the first dot names the
     * section on its tab. Static, so duplicates are found when the container is compiled.
     */
    public static function key(): string;

    /**
     * Top-level admin payload keys this section reads and writes; no two sections may claim the same key.
     *
     * @return list<string>
     */
    public static function payloadKeys(): array;

    /**
     * One of the FormSettingsTab constants, or a host's own tab key.
     */
    public function tab(): string;

    /**
     * Order within the tab, in steps of 100 so others can slot in between.
     */
    public function position(): int;

    /**
     * Whether the section exists in this installation. Depends on installation and configuration only, never on
     * the current user: Sulu caches form metadata.
     */
    public function isAvailable(): bool;

    public function build(SettingsSectionBuilder $section): void;

    /**
     * @return array<string, mixed> values merged into the form resource, keyed by payload key
     */
    public function read(WizardFormInterface $form): array;

    /**
     * Stores this section's values from the raw admin payload; a missing key keeps the stored value. The caller
     * flushes.
     *
     * @param array<string, mixed> $payload
     *
     * @throws InvalidWizardDefinition
     */
    public function write(WizardFormInterface $form, array $payload): void;
}
