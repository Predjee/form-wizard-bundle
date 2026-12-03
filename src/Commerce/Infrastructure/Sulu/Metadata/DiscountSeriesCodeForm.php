<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Metadata;

use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminFormBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminFormInterface;

/**
 * One code of a series: everything comes from the series, so it can only be switched off on its own.
 *
 * @internal
 */
final readonly class DiscountSeriesCodeForm implements AdminFormInterface
{
    private const string CODE = 'yiggle_form_wizard.commerce.discount_codes.';

    private const string SERIES = 'yiggle_form_wizard.commerce.discount_series.';

    #[\Override]
    public static function key(): string
    {
        return CommerceAdminKeys::FORM_SERIES_CODE;
    }

    #[\Override]
    public function build(AdminFormBuilder $form): void
    {
        $form->text('code', self::CODE . 'code')->colspan(6)->readOnly();
        $form->checkbox('active', self::CODE . 'active')->colspan(6)->help(self::SERIES . 'code_active_info');
        $form->text('seriesName', self::SERIES . 'series')->colspan(6)->readOnly();
        $form->text('usedOn', self::SERIES . 'used_on')->colspan(6)->readOnly()->visibleIf('usedOnForm');
        $form->field('openSubmissions', 'fw_view_link')->colspan(6)->visibleIf('usedOnForm')
            ->param('view', FormAdminKeys::EDIT_VIEW . '.submissions')
            ->param('label', self::SERIES . 'open_submissions')
            ->param('id_property', 'usedOnForm');
    }
}
