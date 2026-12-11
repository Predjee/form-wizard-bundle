<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Infrastructure\Sulu\Metadata;

use Yiggle\Hive\Discount\Application\Admin\DiscountAdminKeys;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormBuilder;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormInterface;

/**
 * An existing series: changes apply to all its codes; *Add codes* makes more in the same format on save.
 *
 * @internal
 */
final readonly class DiscountCodeSeriesForm implements AdminFormInterface
{
    private const string LABEL = 'yiggle_hive.commerce.discount_series.';

    public function __construct(
        private DiscountAmountFields $amount,
    ) {
    }

    #[\Override]
    public static function key(): string
    {
        return DiscountAdminKeys::FORM_DISCOUNT_SERIES;
    }

    #[\Override]
    public function build(AdminFormBuilder $form): void
    {
        $form->text('usage', self::LABEL . 'usage')->colspan(6)->readOnly();
        $form->number('addCodes', self::LABEL . 'add_codes')->colspan(6)->help(self::LABEL . 'add_codes_info')
            ->param('min', 0);
        DiscountCodeSeriesTerms::build($form, $this->amount);
    }
}
