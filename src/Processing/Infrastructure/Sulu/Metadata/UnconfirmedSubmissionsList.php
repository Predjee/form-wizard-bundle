<?php

declare(strict_types=1);

namespace Yiggle\Hive\Processing\Infrastructure\Sulu\Metadata;

use Yiggle\Hive\Form\Application\Admin\Metadata\AdminListBuilder;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminListInterface;
use Yiggle\Hive\Processing\Application\Admin\ProcessingAdminKeys;

/**
 * @internal
 */
final readonly class UnconfirmedSubmissionsList implements AdminListInterface
{
    #[\Override]
    public static function key(): string
    {
        return ProcessingAdminKeys::LIST_KEY_UNCONFIRMED;
    }

    #[\Override]
    public function build(AdminListBuilder $list): void
    {
        $list->column('reference', 'yiggle_hive.processing.columns.reference')->alwaysVisible()->notSortable()->shrink();
        $list->column('createdAt', 'yiggle_hive.submission.date')->alwaysVisible()->notSortable()
            ->type('datetime')->shrink();
        $list->column('form', 'yiggle_hive.processing.columns.form')->alwaysVisible()->notSortable();
        $list->column('status', 'yiggle_hive.submission.status')->alwaysVisible()->notSortable()->shrink();
    }
}
