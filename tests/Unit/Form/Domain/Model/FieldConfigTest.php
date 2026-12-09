<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Model\FieldConfig;

final class FieldConfigTest extends TestCase
{
    public function testHasTreatsMissingNullAndEmptyStringAsAbsent(): void
    {
        $config = FieldConfig::of([
            'empty' => '',
            'null' => null,
            'zero' => 0,
            'false' => false,
        ]);

        self::assertFalse($config->has('missing'));
        self::assertFalse($config->has('empty'));
        self::assertFalse($config->has('null'));
        self::assertTrue($config->has('zero'));
        self::assertTrue($config->has('false'));
    }

    public function testStringFallsBackForMissingEmptyAndNonScalarValues(): void
    {
        $config = FieldConfig::of([
            'text' => 'hello',
            'number' => 12,
            'empty' => '',
            'array' => ['x'],
            'blank' => '   ',
        ]);

        self::assertSame('hello', $config->string('text'));
        self::assertSame('12', $config->string('number'));
        self::assertSame('fallback', $config->string('missing', 'fallback'));
        self::assertSame('fallback', $config->string('empty', 'fallback'));
        self::assertSame('fallback', $config->string('array', 'fallback'));

        self::assertSame('hello', $config->nullableString('text'));
        self::assertNull($config->nullableString('blank'));
        self::assertNull($config->nullableString('array'));
    }

    public function testNumbersAcceptOnlyNumericValues(): void
    {
        $config = FieldConfig::of([
            'int' => '42',
            'float' => '1.5',
            'word' => 'abc',
            'bool' => true,
        ]);

        self::assertSame(42, $config->int('int'));
        self::assertSame(1, $config->int('float'));
        self::assertSame(7, $config->int('word', 7));
        self::assertSame(7, $config->int('bool', 7));
        self::assertNull($config->nullableInt('word'));
        self::assertSame(42, $config->nullableInt('int'));

        self::assertSame(1.5, $config->float('float'));
        self::assertSame(2.5, $config->float('missing', 2.5));
        self::assertNull($config->nullableFloat('word'));
        self::assertSame(42.0, $config->nullableFloat('int'));
    }

    public function testBoolUnderstandsCommonEncodingsAndFallsBackOtherwise(): void
    {
        $config = FieldConfig::of([
            'true' => true,
            'one' => 1,
            'oneString' => '1',
            'trueString' => 'true',
            'zero' => 0,
            'zeroString' => '0',
            'falseString' => 'false',
            'other' => 'yes',
        ]);

        self::assertTrue($config->bool('true'));
        self::assertTrue($config->bool('one'));
        self::assertTrue($config->bool('oneString'));
        self::assertTrue($config->bool('trueString'));
        self::assertFalse($config->bool('zero', true));
        self::assertFalse($config->bool('zeroString', true));
        self::assertFalse($config->bool('falseString', true));
        self::assertTrue($config->bool('other', true));
        self::assertFalse($config->bool('missing'));
    }

    public function testOptionsSkipIncompleteEntriesAndFillMissingKeys(): void
    {
        $config = FieldConfig::of([
            'options' => [
                [
                    'label' => 'Five km',
                    'value' => 5,
                    'price' => '4.50',
                ],
                [
                    'label' => 'No value',
                ],
                [
                    'label' => ['nested'],
                    'value' => 'x',
                ],
                'not an array',
                [
                    'label' => 'Ten km',
                    'value' => '10',
                    'capacity' => 100,
                    'conditions' => [],
                ],
            ],
        ]);

        self::assertSame([
            [
                'label' => 'Five km',
                'value' => '5',
                'price' => '4.50',
                'capacity' => null,
                'conditions' => null,
                'priceCents' => null,
                'taxCategory' => null,
                'supplyKind' => null,
                'itemReference' => null,
            ],
            [
                'label' => 'Ten km',
                'value' => '10',
                'price' => null,
                'capacity' => 100,
                'conditions' => [],
                'priceCents' => null,
                'taxCategory' => null,
                'supplyKind' => null,
                'itemReference' => null,
            ],
        ], $config->options());
    }

    public function testOptionsIsEmptyWhenNotAList(): void
    {
        self::assertSame([], FieldConfig::of([])->options());
        self::assertSame([], FieldConfig::of([
            'options' => 'a,b',
        ])->options());
    }

    public function testStringsKeepsScalarsAsAReindexedList(): void
    {
        $config = FieldConfig::of([
            'list' => [
                'a' => 'pdf',
                'b' => ['nested'],
                'c' => 3,
                'd' => null,
            ],
            'scalar' => 'pdf',
        ]);

        self::assertSame(['pdf', '3'], $config->strings('list'));
        self::assertSame([], $config->strings('scalar'));
        self::assertSame([], $config->strings('missing'));
    }

    public function testGetAndToArrayExposeRawValues(): void
    {
        $values = [
            'a' => [
                'x' => 1,
            ],
        ];
        $config = new FieldConfig($values);

        self::assertSame([
            'x' => 1,
        ], $config->get('a'));
        self::assertNull($config->get('missing'));
        self::assertSame($values, $config->toArray());
    }
}
