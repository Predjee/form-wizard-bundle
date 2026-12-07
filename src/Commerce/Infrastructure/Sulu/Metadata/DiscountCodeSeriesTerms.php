<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Sulu\Metadata;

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

    public static function build(AdminFormBuilder $form): void
    {
        $form->text('name', self::SERIES . 'name')->colspan(6)->required()->help(self::SERIES . 'name_info');
        $form->checkbox('active', self::CODE . 'active')->colspan(6)->param('default_value', true);
        $form->singleSelect('type', self::CODE . 'type')->required()
            ->param('display', 'cards')
            ->defaultValue('percentage')
            ->choices([
                'percentage' => self::CODE . 'type_percentage',
                'fixed' => self::CODE . 'type_fixed',
            ]);
        $form->number('value', self::CODE . 'value')->colspan(6)->required()
            ->param('min', 0)
            ->param('step', '0.01');
        $form->dateTime('validFrom', self::CODE . 'valid_from')->colspan(6);
        $form->dateTime('validUntil', self::CODE . 'valid_until')->colspan(6);
        $form->field('forms', 'wizard_selection', self::CODE . 'forms')->help(self::CODE . 'forms_info')
            ->paramList('request_parameters', [
                'editable' => 'true',
            ]);
    }
}
