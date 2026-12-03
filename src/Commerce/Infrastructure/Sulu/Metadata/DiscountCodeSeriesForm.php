<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Metadata;

use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminFormBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminFormInterface;

/**
 * An existing series: changes apply to all its codes; *Add codes* makes more in the same format on save.
 *
 * @internal
 */
final readonly class DiscountCodeSeriesForm implements AdminFormInterface
{
    private const string LABEL = 'yiggle_form_wizard.commerce.discount_series.';

    #[\Override]
    public static function key(): string
    {
        return CommerceAdminKeys::FORM_DISCOUNT_SERIES;
    }

    #[\Override]
    public function build(AdminFormBuilder $form): void
    {
        $form->text('usage', self::LABEL . 'usage')->colspan(6)->readOnly();
        $form->number('addCodes', self::LABEL . 'add_codes')->colspan(6)->help(self::LABEL . 'add_codes_info')
            ->param('min', 0);
        DiscountCodeSeriesTerms::build($form);
    }
}
