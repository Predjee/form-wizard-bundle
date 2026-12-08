<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Sulu\Metadata;

use Yiggle\Hive\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminListBuilder;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminListInterface;

/**
 * @internal Single codes and code series in one list (FW-1018).
 */
final readonly class DiscountsList implements AdminListInterface
{
    private const string LABEL = 'yiggle_hive.commerce.discount_codes.';

    #[\Override]
    public static function key(): string
    {
        return CommerceAdminKeys::LIST_KEY_DISCOUNTS;
    }

    #[\Override]
    public function build(AdminListBuilder $list): void
    {
        $list->column('name', self::LABEL . 'name')->alwaysVisible()->searchable()->notSortable();
        $list->column('kindLabel', self::LABEL . 'kind')->alwaysVisible()->notSortable()->shrink();
        $list->column('discount', self::LABEL . 'discount')->alwaysVisible()->notSortable()->shrink();
        $list->column('validUntil', self::LABEL . 'valid_until')->alwaysVisible()->notSortable()->type('datetime')->shrink();
        $list->column('uses', self::LABEL . 'uses')->alwaysVisible()->notSortable()->shrink();
        $list->column('forms', self::LABEL . 'forms')->alwaysVisible()->notSortable()->shrink();
        $list->column('active', self::LABEL . 'active')->alwaysVisible()->notSortable()->type('bool')->shrink();
    }
}
