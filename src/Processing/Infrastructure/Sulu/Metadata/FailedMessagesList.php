<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\Infrastructure\Sulu\Metadata;

use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListInterface;
use Yiggle\FormWizardBundle\Processing\Application\Admin\ProcessingAdminKeys;

/**
 * @internal
 */
final readonly class FailedMessagesList implements AdminListInterface
{
    private const string LABEL = 'yiggle_form_wizard.processing.columns.';

    #[\Override]
    public static function key(): string
    {
        return ProcessingAdminKeys::LIST_KEY_FAILED_MESSAGES;
    }

    #[\Override]
    public function build(AdminListBuilder $list): void
    {
        $list->column('id', self::LABEL . 'id')->visible()->notSortable()->shrink();
        $list->column('failedAt', self::LABEL . 'failed_at')->alwaysVisible()->notSortable()->type('datetime')->shrink();
        $list->column('message', self::LABEL . 'message')->alwaysVisible()->notSortable();
        $list->column('form', self::LABEL . 'form')->alwaysVisible()->notSortable();
        $list->column('reference', self::LABEL . 'reference')->visible()->notSortable();
        $list->column('retries', self::LABEL . 'retries')->visible()->notSortable()->shrink();
        $list->column('error', self::LABEL . 'error')->alwaysVisible()->notSortable();
        $list->column('errorClass', self::LABEL . 'error_class')->visible()->notSortable();
    }
}
