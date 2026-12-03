<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Metadata;

use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListInterface;

/**
 * The codes of one series: used or not, and where.
 *
 * @internal
 */
final readonly class DiscountSeriesCodesList implements AdminListInterface
{
    private const string CODE = 'yiggle_form_wizard.commerce.discount_codes.';

    private const string SERIES = 'yiggle_form_wizard.commerce.discount_series.';

    #[\Override]
    public static function key(): string
    {
        return CommerceAdminKeys::LIST_KEY_SERIES_CODES;
    }

    #[\Override]
    public function build(AdminListBuilder $list): void
    {
        $list->column('code', self::CODE . 'code')->alwaysVisible()->searchable()->notSortable();
        $list->column('used', self::SERIES . 'code_used')->alwaysVisible()->notSortable()->type('bool')->shrink();
        $list->column('usedOn', self::SERIES . 'used_on')->alwaysVisible()->notSortable();
        $list->column('active', self::CODE . 'active')->alwaysVisible()->notSortable()->type('bool')->shrink();
    }
}
