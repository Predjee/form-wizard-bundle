<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Infrastructure\Sulu\Metadata;

use Yiggle\Hive\Discount\Application\Admin\DiscountAdminKeys;
use Yiggle\Hive\Discount\Domain\DiscountCodeGenerator;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormBuilder;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormInterface;

/**
 * A new series: its shared settings plus how many codes to make and how they look.
 *
 * @internal
 */
final readonly class DiscountCodeSeriesAddForm implements AdminFormInterface
{
    private const string LABEL = 'yiggle_hive.commerce.discount_series.';

    public function __construct(
        private DiscountAmountFields $amount,
    ) {
    }

    #[\Override]
    public static function key(): string
    {
        return DiscountAdminKeys::FORM_DISCOUNT_SERIES_ADD;
    }

    #[\Override]
    public function build(AdminFormBuilder $form): void
    {
        DiscountCodeSeriesTerms::build($form, $this->amount);
        $form->number('count', self::LABEL . 'count')->colspan(4)->required()->help(self::LABEL . 'count_info')
            ->param('min', 1);
        $form->text('prefix', self::LABEL . 'prefix')->colspan(4)->help(self::LABEL . 'prefix_info');
        $form->number('codeLength', self::LABEL . 'code_length')->colspan(4)->help(self::LABEL . 'code_length_info')
            ->defaultValue(DiscountCodeGenerator::DEFAULT_LENGTH)
            ->param('min', DiscountCodeGenerator::MIN_LENGTH)
            ->param('max', DiscountCodeGenerator::MAX_LENGTH);
    }
}
