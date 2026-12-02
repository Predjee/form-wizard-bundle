<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\UserInterface\FieldType;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\Validation;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\IntegerFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\NumberFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\QuantityWithPriceFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\NumberRangeConstraint;

/**
 * FW-920: Symfony throws on a Range with both bounds and separate min/max messages, which broke every quantity field
 * and every number field with a minimum and a maximum on the website.
 */
final class NumberRangeConstraintTest extends TestCase
{
    /**
     * @return iterable<string, array{int|null, int|null, int, list<string>}>
     */
    public static function ranges(): iterable
    {
        yield 'both bounds' => [1, 5, 9, ['yiggle_form_wizard.form.validation.range.between']];
        yield 'only a minimum' => [1, null, 0, ['yiggle_form_wizard.form.validation.range.min 1']];
        yield 'only a maximum' => [null, 5, 9, ['yiggle_form_wizard.form.validation.range.max 5']];
        yield 'within the bounds' => [1, 5, 3, []];
    }

    /**
     * @param list<string> $messages
     */
    #[DataProvider('ranges')]
    public function testValidatesWithOneReadableMessage(?int $min, ?int $max, int $value, array $messages): void
    {
        $violations = Validation::createValidator()->validate($value, NumberRangeConstraint::create(new IdentityTranslator(), $min, $max));

        self::assertSame($messages, array_map(static fn (\Symfony\Component\Validator\ConstraintViolationInterface $violation): string => (string) $violation->getMessage(), iterator_to_array($violations, false)));
    }

    public function testNumericFieldsWithBothBoundsBuildTheirConstraints(): void
    {
        $translator = new IdentityTranslator();

        self::assertNotEmpty(new IntegerFieldTypeHandler($translator)->getConstraints([
            'min' => 0,
            'max' => 120,
        ]));
        self::assertNotEmpty(new NumberFieldTypeHandler($translator)->getConstraints([
            'min' => 0.5,
            'max' => 9.5,
        ]));
        self::assertNotEmpty(new QuantityWithPriceFieldTypeHandler($translator)->getConstraints([
            'maxQuantity' => 5,
        ]));
    }
}
