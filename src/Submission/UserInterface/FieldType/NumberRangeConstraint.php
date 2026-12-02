<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\FieldType;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Range validation for numeric fields. Symfony rejects separate min and max messages once both bounds are set,
 * so a field with both gets one "from ... to ..." message.
 *
 * @internal
 */
final class NumberRangeConstraint
{
    private const string DOMAIN = 'yiggle_form_wizard';

    public static function create(TranslatorInterface $translator, int|float|null $min, int|float|null $max): Assert\Range
    {
        if ($min !== null && $max !== null) {
            return new Assert\Range(
                notInRangeMessage: $translator->trans('yiggle_form_wizard.form.validation.range.between', [], self::DOMAIN),
                min: $min,
                max: $max,
            );
        }

        return new Assert\Range(
            minMessage: $translator->trans('yiggle_form_wizard.form.validation.range.min', [], self::DOMAIN) . ' {{ limit }}',
            maxMessage: $translator->trans('yiggle_form_wizard.form.validation.range.max', [], self::DOMAIN) . ' {{ limit }}',
            min: $min,
            max: $max,
        );
    }
}
