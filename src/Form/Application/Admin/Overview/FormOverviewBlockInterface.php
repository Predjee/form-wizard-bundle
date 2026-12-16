<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Overview;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * Contributed by the context that owns the data.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface FormOverviewBlockInterface
{
    public const string TAG = 'yiggle_hive.admin.overview_block';

    public static function key(): string;

    /**
     * Null when the current user may not see it.
     *
     * @return array<string, mixed>|null
     */
    public function read(FormInterface $form): ?array;
}
