<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Metadata;

/**
 * Replace or remove a bundle list by decorating its service. Autoconfigured services are tagged automatically.
 *
 * @api
 */
interface AdminListInterface
{
    public const string TAG = 'yiggle_hive.admin.list';

    /**
     * Static, so duplicates are found when the container is compiled.
     */
    public static function key(): string;

    public function build(AdminListBuilder $list): void;
}
