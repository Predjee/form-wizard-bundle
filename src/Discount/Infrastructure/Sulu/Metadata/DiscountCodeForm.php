<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Infrastructure\Sulu\Metadata;

use Yiggle\Hive\Discount\Application\Admin\DiscountAdminKeys;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormBuilder;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormInterface;

/**
 * @internal
 */
final readonly class DiscountCodeForm implements AdminFormInterface
{
    private const string LABEL = 'yiggle_hive.commerce.discount_codes.';

    public function __construct(
        private DiscountAmountFields $amount,
    ) {
    }

    #[\Override]
    public static function key(): string
    {
        return DiscountAdminKeys::FORM_DISCOUNT_CODE;
    }

    #[\Override]
    public function build(AdminFormBuilder $form): void
    {
        $form->text('code', self::LABEL . 'code')->colspan(6)->required()->help(self::LABEL . 'code_info');
        $this->amount->build($form);
        $form->dateTime('validFrom', self::LABEL . 'valid_from')->colspan(6);
        $form->dateTime('validUntil', self::LABEL . 'valid_until')->colspan(6);
        $form->number('maxUses', self::LABEL . 'max_uses')->colspan(6)->help(self::LABEL . 'max_uses_info')
            ->param('min', 1);
        $form->field('forms', 'hive_form_selection', self::LABEL . 'forms')->help(self::LABEL . 'forms_info')
            ->paramList('request_parameters', [
                'editable' => 'true',
            ]);
        $form->switch('active', self::LABEL . 'active_switch')->param('default_value', true);
    }
}
