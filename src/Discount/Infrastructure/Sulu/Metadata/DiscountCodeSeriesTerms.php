<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Infrastructure\Sulu\Metadata;

use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormBuilder;

/**
 * The fields a series shares with all its codes, on both the add and the edit form.
 *
 * @internal
 */
final class DiscountCodeSeriesTerms
{
    private const string CODE = 'yiggle_hive.commerce.discount_codes.';

    private const string SERIES = 'yiggle_hive.commerce.discount_series.';

    private function __construct()
    {
    }

    public static function build(AdminFormBuilder $form, DiscountAmountFields $amount): void
    {
        $form->text('name', self::SERIES . 'name')->colspan(6)->required()->help(self::SERIES . 'name_info');
        $amount->build($form);
        $form->dateTime('validFrom', self::CODE . 'valid_from')->colspan(6);
        $form->dateTime('validUntil', self::CODE . 'valid_until')->colspan(6);
        $form->field('forms', 'hive_form_selection', self::CODE . 'forms')->help(self::CODE . 'forms_info')
            ->paramList('request_parameters', [
                'editable' => 'true',
            ]);
        $form->switch('active', self::SERIES . 'active_switch')->param('default_value', true);
    }
}
