<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\Infrastructure\Sulu\Metadata;

use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListInterface;
use Yiggle\FormWizardBundle\Processing\Application\Admin\ProcessingAdminKeys;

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
        $list->column('id', 'yiggle_form_wizard.processing.columns.reference')->alwaysVisible()->notSortable();
        $list->column('createdAt', 'yiggle_form_wizard.submission.date')->alwaysVisible()->notSortable()
            ->type('datetime')->shrink();
        $list->column('form', 'yiggle_form_wizard.processing.columns.form')->alwaysVisible()->notSortable();
        $list->column('status', 'yiggle_form_wizard.submission.status')->alwaysVisible()->notSortable()->shrink();
    }
}
