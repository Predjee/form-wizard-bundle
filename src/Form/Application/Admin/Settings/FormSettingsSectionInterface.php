<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Settings;

use Yiggle\Hive\Form\Application\Validation\InvalidFormDefinition;
use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * Replace or remove a bundle section by decorating its service. Autoconfigured services are tagged automatically.
 *
 * @api
 */
interface FormSettingsSectionInterface
{
    public const string TAG = 'yiggle_hive.admin.settings_section';

    /**
     * Prefixed by its owner (`form.privacy`, `app.cost_center`); the part after the first dot names it on its tab.
     * Static, so duplicates are found when the container is compiled.
     */
    public static function key(): string;

    /**
     * No two sections may claim the same key.
     *
     * @return list<string>
     */
    public static function payloadKeys(): array;

    /**
     * One of the FormSettingsTab constants, or a host's own tab key.
     */
    public function tab(): string;

    /**
     * In steps of 100, so others can slot in between.
     */
    public function position(): int;

    /**
     * Depends on installation and configuration only, never on the current user: Sulu caches form metadata.
     */
    public function isAvailable(): bool;

    public function build(SettingsSectionBuilder $section): void;

    /**
     * @return array<string, mixed> values merged into the form resource, keyed by payload key
     */
    public function read(FormInterface $form): array;

    /**
     * A missing key keeps the stored value. The caller flushes.
     *
     * @param array<string, mixed> $payload
     * @throws InvalidFormDefinition
     */
    public function write(FormInterface $form, array $payload): void;
}
