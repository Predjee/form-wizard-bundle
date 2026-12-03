<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Metadata;

use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListInterface;

/**
 * @internal
 */
final readonly class DiscountCodeSeriesList implements AdminListInterface
{
    private const string CODE = 'yiggle_form_wizard.commerce.discount_codes.';

    private const string SERIES = 'yiggle_form_wizard.commerce.discount_series.';

    #[\Override]
    public static function key(): string
    {
        return CommerceAdminKeys::LIST_KEY_DISCOUNT_SERIES;
    }

    #[\Override]
    public function build(AdminListBuilder $list): void
    {
        $list->column('name', self::SERIES . 'name')->alwaysVisible()->searchable()->notSortable();
        $list->column('discount', self::CODE . 'discount')->alwaysVisible()->notSortable()->shrink();
        $list->column('validUntil', self::CODE . 'valid_until')->alwaysVisible()->notSortable()->type('datetime')->shrink();
        $list->column('codes', self::SERIES . 'codes')->alwaysVisible()->notSortable()->shrink();
        $list->column('used', self::SERIES . 'used')->alwaysVisible()->notSortable()->shrink();
        $list->column('left', self::SERIES . 'left')->alwaysVisible()->notSortable()->shrink();
        $list->column('active', self::CODE . 'active')->alwaysVisible()->notSortable()->type('bool')->shrink();
    }
}
