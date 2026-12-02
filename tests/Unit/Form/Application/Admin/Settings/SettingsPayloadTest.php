<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Application\Admin\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;

final class SettingsPayloadTest extends TestCase
{
    public function testMissingAndNullValuesReadAsNull(): void
    {
        $payload = new SettingsPayload([
            'title' => null,
        ]);

        self::assertTrue($payload->has('title'));
        self::assertFalse($payload->has('other'));
        self::assertNull($payload->string('title'));
        self::assertNull($payload->bool('other'));
        self::assertNull($payload->rows('other'));
    }

    public function testStringOrKeepsTheCurrentValueOnlyWhenTheKeyIsMissing(): void
    {
        $payload = new SettingsPayload([
            'cleared' => null,
            'sent' => 'New',
        ]);

        self::assertSame('Stored', $payload->stringOr('missing', 'Stored'));
        self::assertNull($payload->stringOr('cleared', 'Stored'));
        self::assertSame('New', $payload->stringOr('sent', 'Stored'));
    }

    public function testReadsTypedValues(): void
    {
        $payload = new SettingsPayload([
            'flag' => true,
            'count' => 3,
            'choice' => 'default',
            'link' => [
                'href' => '1',
            ],
            'rows' => [[
                'url' => 'https://example.com',
            ]],
        ]);

        self::assertTrue($payload->bool('flag'));
        self::assertSame(3, $payload->int('count'));
        self::assertSame(3, $payload->intOrString('count'));
        self::assertSame('default', $payload->intOrString('choice'));
        self::assertSame([
            'href' => '1',
        ], $payload->object('link'));
        self::assertSame([[
            'url' => 'https://example.com',
        ]], $payload->rows('rows'));
    }

    /**
     * @param \Closure(SettingsPayload): mixed $read
     */
    #[DataProvider('wrongTypes')]
    public function testAValueOfTheWrongTypeIsRejected(mixed $value, \Closure $read): void
    {
        $this->expectException(InvalidWizardDefinition::class);
        $this->expectExceptionMessage('"key"');

        $read(new SettingsPayload([
            'key' => $value,
        ]));
    }

    /**
     * @return iterable<string, array{mixed, \Closure(SettingsPayload): mixed}>
     */
    public static function wrongTypes(): iterable
    {
        yield 'number as text' => [
            1,
            static fn (SettingsPayload $payload): ?string => $payload->string('key'),
        ];
        yield 'text as flag' => [
            'true',
            static fn (SettingsPayload $payload): ?bool => $payload->bool('key'),
        ];
        yield 'text as number' => [
            '5',
            static fn (SettingsPayload $payload): ?int => $payload->int('key'),
        ];
        yield 'list as object' => [['a'],
            static fn (SettingsPayload $payload): ?array => $payload->object('key')];
        yield 'object as rows' => [[
            'a' => 1,
        ],
            static fn (SettingsPayload $payload): ?array => $payload->rows('key')];
        yield 'rows with a scalar' => [['a'],
            static fn (SettingsPayload $payload): ?array => $payload->rows('key')];
    }

    #[DataProvider('switches')]
    public function testSwitchedValues(?bool $switch, ?string $value, ?string $expected): void
    {
        self::assertSame($expected, new SettingsPayload([
            'on' => $switch,
        ])->switched('on', $value, 'value'));
    }

    /**
     * @return iterable<string, array{?bool, ?string, ?string}>
     */
    public static function switches(): iterable
    {
        yield 'no switch keeps the value' => [null, 'x', 'x'];
        yield 'on keeps the value' => [true, 'x', 'x'];
        yield 'off clears the value' => [false, 'x', null];
    }

    public function testASwitchThatIsOnNeedsAValue(): void
    {
        try {
            new SettingsPayload([
                'on' => true,
            ])->switched('on', null, 'value');
            self::fail('A switch that is on without a value must be rejected.');
        } catch (InvalidWizardDefinition $exception) {
            self::assertSame('value', $exception->property);
        }
    }
}
