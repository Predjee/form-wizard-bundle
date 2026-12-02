<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Metadata;

use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListInterface;

/**
 * @internal
 */
final readonly class DiscountCodesList implements AdminListInterface
{
    private const string LABEL = 'yiggle_form_wizard.commerce.discount_codes.';

    #[\Override]
    public static function key(): string
    {
        return CommerceAdminKeys::LIST_KEY_DISCOUNT_CODES;
    }

    #[\Override]
    public function build(AdminListBuilder $list): void
    {
        $list->column('code', self::LABEL . 'code')->alwaysVisible()->searchable()->notSortable();
        $list->column('discount', self::LABEL . 'discount')->alwaysVisible()->notSortable()->shrink();
        $list->column('validUntil', self::LABEL . 'valid_until')->alwaysVisible()->notSortable()->type('datetime')->shrink();
        $list->column('uses', self::LABEL . 'uses')->alwaysVisible()->notSortable()->shrink();
        $list->column('forms', self::LABEL . 'forms')->alwaysVisible()->notSortable()->shrink();
        $list->column('active', self::LABEL . 'active')->alwaysVisible()->notSortable()->type('bool')->shrink();
    }
}
