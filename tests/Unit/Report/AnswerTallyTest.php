<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Report;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Application\Report\AnswerTally;
use Yiggle\FormWizardBundle\Application\Report\ReportField;

final class AnswerTallyTest extends TestCase
{
    public function testCountsTopLevelAnswersIncludingMultipleChoicesAndBooleans(): void
    {
        $day = new ReportField('s1::day', 's1', 'day', null, 'Day', '', []);
        $shirt = new ReportField('s1::shirt', 's1', 'shirt', null, 'Shirt', '', []);
        $tally = new AnswerTally([$day, $shirt]);

        $tally->add([
            's1' => [
                'day' => ['mon', 'tue'],
                'shirt' => true,
            ],
        ]);
        $tally->add([
            's1' => [
                'day' => 'mon',
                'shirt' => '0',
            ],
        ]);
        $tally->add([
            's1' => [
                'day' => '',
                'shirt' => null,
            ],
        ]);
        $tally->add([]);

        self::assertSame(2, $tally->count('s1::day', 'mon'));
        self::assertSame(1, $tally->count('s1::day', 'tue'));
        self::assertSame(0, $tally->count('s1::day', 'wed'));
        self::assertSame(1, $tally->count('s1::shirt', '1'));
        self::assertSame(1, $tally->count('s1::shirt', '0'));
    }

    public function testCountsGroupFieldsPerRowAndRowsOncePerGroup(): void
    {
        $distance = new ReportField('s2::participants::distance', 's2', 'distance', 'participants', 'Participants › Distance', 'Participants', []);
        $medal = new ReportField('s2::participants::medal', 's2', 'medal', 'participants', 'Participants › Medal', 'Participants', []);
        $tally = new AnswerTally([$distance, $medal]);

        $tally->add([
            's2' => [
                'participants' => [
                    [
                        'distance' => '5',
                        'medal' => '1',
                    ],
                    [
                        'distance' => '10',
                        'medal' => '0',
                    ],
                    [
                        'distance' => '5',
                    ],
                ],
            ],
        ]);
        $tally->add([
            's2' => [
                'participants' => [[
                    'distance' => '5',
                ]],
            ],
        ]);
        $tally->add([
            's2' => [
                'participants' => 'broken',
            ],
        ]);

        self::assertSame(4, $tally->rows($distance->groupKey()));
        self::assertSame(3, $tally->count($distance->key, '5'));
        self::assertSame(1, $tally->count($distance->key, '10'));
        self::assertSame(1, $tally->count($medal->key, '1'));
    }
}
