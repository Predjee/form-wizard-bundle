<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\UserInterface\FieldType\Handler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\ChoiceWithPriceFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\HiddenFieldTypeHandler;

final class PrefillValueTest extends TestCase
{
    private const array OPTIONS = [
        'options' => [
            [
                'label' => 'Gold',
                'value' => 'gold',
                'price' => '25',
            ],
            [
                'label' => 'Silver',
                'value' => 'silver',
                'price' => '10',
            ],
        ],
    ];

    #[DataProvider('choiceLinks')]
    public function testChoiceAcceptsOnlyConfiguredOptions(bool $multiple, string $raw, mixed $expected): void
    {
        $handler = new ChoiceWithPriceFieldTypeHandler(new IdentityTranslator());

        self::assertSame($expected, $handler->prefillValue([
            ...self::OPTIONS,
            'multiple' => $multiple,
        ], $raw));
    }

    /**
     * @return iterable<string, array{bool, string, mixed}>
     */
    public static function choiceLinks(): iterable
    {
        yield 'existing option' => [false, 'gold', 'gold'];
        yield 'trimmed option' => [false, ' silver ', 'silver'];
        yield 'unknown option' => [false, 'platinum', null];
        yield 'empty value' => [false, '', null];
        yield 'only separators' => [false, ' , ', null];
        yield 'two values on a single choice' => [false, 'gold,silver', null];
        yield 'two values on a multiple choice' => [true, 'gold, silver,gold', ['gold', 'silver']];
        yield 'one unknown value poisons a multiple choice' => [true, 'gold,platinum', null];
    }

    #[DataProvider('hiddenLinks')]
    public function testHiddenValueIsPlainTextWithinTheLimit(string $raw, ?string $expected): void
    {
        self::assertSame($expected, new HiddenFieldTypeHandler()->prefillValue([], $raw));
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function hiddenLinks(): iterable
    {
        yield 'plain text' => ['newsletter', 'newsletter'];
        yield 'control characters and spaces removed' => [" news\x00letter\n ", 'newsletter'];
        yield 'empty after cleaning' => [" \t\x7F", null];
        yield 'at the limit' => [str_repeat('a', 255), str_repeat('a', 255)];
        yield 'over the limit' => [str_repeat('a', 256), null];
    }

    public function testHiddenFixedValueIsCleanedTheSameWay(): void
    {
        $handler = new HiddenFieldTypeHandler();

        self::assertNull($handler->fixedValue([]));
        self::assertNull($handler->fixedValue([
            'value' => '   ',
        ]));
        self::assertSame('direct', $handler->fixedValue([
            'value' => " direct\r\n",
        ]));
    }
}
