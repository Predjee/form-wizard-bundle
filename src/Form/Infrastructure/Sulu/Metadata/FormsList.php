<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Metadata;

use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminListBuilder;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminListInterface;
use Yiggle\Hive\Form\Domain\Model\Form;

/**
 * @internal
 */
final readonly class FormsList implements AdminListInterface
{
    #[\Override]
    public static function key(): string
    {
        return FormAdminKeys::LIST_KEY;
    }

    #[\Override]
    public function build(AdminListBuilder $list): void
    {
        $list->entity(Form::class);
        $list->column('id', 'yiggle_hive.admin.id')->entityField('uuid');
        $list->column('title', 'yiggle_hive.form.title')->visible()->searchable();
        $list->column('places', 'yiggle_hive.form.places')->visible()->notSortable()
            ->entityField('availabilitySettings.maxRegistrations');
        $list->column('status', 'yiggle_hive.form.status')->visible()->shrink()->entityField('published');
        // Only for the filter on trashed forms.
        $list->column('trashedAt')->neverVisible();
        // Only for the filter on the form kind.
        $list->column('kind')->neverVisible();
    }
}
