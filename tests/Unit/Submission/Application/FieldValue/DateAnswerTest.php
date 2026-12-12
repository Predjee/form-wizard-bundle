<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Application\FieldValue;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Submission\Application\FieldValue\DateAnswer;

final class DateAnswerTest extends TestCase
{
    public function testADateStoredBefore06AsADateTimeObjectIsRead(): void
    {
        $stored = [
            'date' => '1990-05-17 00:00:00.000000',
            'timezone_type' => 3,
            'timezone' => 'Europe/Amsterdam',
        ];

        self::assertSame('17-05-1990', DateAnswer::fromStored($stored)?->format('d-m-Y'));
    }

    public function testADateStringIsRead(): void
    {
        self::assertSame('17-05-1990', DateAnswer::fromStored('1990-05-17')?->format('d-m-Y'));
    }

    public function testAnythingElseIsNoDate(): void
    {
        self::assertNull(DateAnswer::fromStored('17 May'));
        self::assertNull(DateAnswer::fromStored('1990-02-31'));
        self::assertNull(DateAnswer::fromStored([
            'date' => '1990-05-17',
        ]));
        self::assertNull(DateAnswer::fromStored(null));
    }

    public function testDatesAreStoredAsDateStringsAlsoInsideRepeatableGroups(): void
    {
        $date = new \DateTimeImmutable('1990-05-17 13:45', new \DateTimeZone('Europe/Amsterdam'));

        self::assertSame([
            'step' => [
                'birthDate' => '1990-05-17',
                'name' => 'Ada',
                'participants' => [[
                    'birthDate' => '1990-05-17',
                ]],
            ],
        ], DateAnswer::storable([
            'step' => [
                'birthDate' => $date,
                'name' => 'Ada',
                'participants' => [[
                    'birthDate' => $date,
                ]],
            ],
        ]));
    }
}
