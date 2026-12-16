<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Metadata;

/**
 * A detail or add form that is no settings tab. Replace or remove a bundle form by decorating its service.
 * Autoconfigured services are tagged automatically.
 *
 * @api
 */
interface AdminFormInterface
{
    public const string TAG = 'yiggle_hive.admin.form';

    /**
     * Static, so duplicates are found when the container is compiled.
     */
    public static function key(): string;

    public function build(AdminFormBuilder $form): void;
}
