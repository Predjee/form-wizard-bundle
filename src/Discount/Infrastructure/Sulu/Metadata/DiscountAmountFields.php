<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Infrastructure\Sulu\Metadata;

use Yiggle\Hive\Discount\Domain\Model\DiscountType;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormBuilder;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;

/**
 * The kind of discount and its amount, shared by codes and series. The amount field follows the kind: a percentage,
 * or an amount in the currency the forms taking codes charge in.
 *
 * @internal
 */
final readonly class DiscountAmountFields
{
    public const string AMOUNT_FIELD_TYPE = 'hive_discount_amount';

    private const string LABEL = 'yiggle_hive.commerce.discount_codes.';

    public function __construct(
        private FormPaymentSettingsRepositoryInterface $paymentSettings,
    ) {
    }

    public function build(AdminFormBuilder $form): void
    {
        $form->singleSelect('type', self::LABEL . 'type')->required()
            ->param('display', 'pills')
            ->defaultValue(DiscountType::Percentage->value)
            ->choices([
                DiscountType::Percentage->value => self::LABEL . 'type_percentage',
                DiscountType::Fixed->value => self::LABEL . 'type_fixed',
            ]);

        $amount = $form->field('value', self::AMOUNT_FIELD_TYPE)->colspan(6)->required();
        $currency = $this->paymentSettings->discountCodeCurrency();
        if ($currency !== null) {
            $amount->param('currency', $currency);
        }
    }
}
