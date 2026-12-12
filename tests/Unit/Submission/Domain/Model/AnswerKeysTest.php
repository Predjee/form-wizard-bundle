<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;

final class AnswerKeysTest extends TestCase
{
    public function testEveryChoiceMadeCanBeFound(): void
    {
        $keys = $this->keysOf([
            'ticket' => 'adult',
            'extras' => ['parking', 'lunch'],
            'lunch' => true,
            'dinner' => false,
            'email' => 'adult@example.test',
            'participants' => [[
                'size' => 'm',
            ], [
                'size' => 'l',
            ]],
        ]);

        foreach ([
            ['step::ticket', 'adult'],
            ['step::extras', 'parking'],
            ['step::extras', 'lunch'],
            ['step::lunch', '1'],
            ['step::dinner', '0'],
            ['step::participants::size', 'm'],
            ['step::participants::size', 'l'],
        ] as [$question, $value]) {
            self::assertStringContainsString(AnswerKeys::needle($question, $value), $keys->value, $question . ' = ' . $value);
        }
        self::assertStringNotContainsString('example.test', $keys->value, 'Only choice questions are kept.');
    }

    public function testAValueIsNotFoundInsideALongerOne(): void
    {
        $keys = $this->keysOf([
            'ticket' => 'adult-plus',
        ]);

        self::assertStringNotContainsString(AnswerKeys::needle('step::ticket', 'adult'), $keys->value);
    }

    public function testNoChoiceLeavesNothingToFind(): void
    {
        self::assertSame(AnswerKeys::none()->value, $this->keysOf([
            'ticket' => '',
            'extras' => [],
        ])->value);
    }

    /**
     * @param array<string, mixed> $answers
     */
    private function keysOf(array $answers): AnswerKeys
    {
        $definition = FormDefinition::fromArray([
            'formUuid' => 'form',
            'steps' => [[
                'uuid' => 'step',
                'fields' => [
                    [
                        'name' => 'ticket',
                        'type' => 'choice',
                    ],
                    [
                        'name' => 'extras',
                        'type' => 'choice',
                    ],
                    [
                        'name' => 'lunch',
                        'type' => 'yes_no',
                    ],
                    [
                        'name' => 'dinner',
                        'type' => 'yes_no',
                    ],
                    [
                        'name' => 'email',
                        'type' => 'email',
                    ],
                    [
                        'name' => 'participants',
                        'type' => 'repeatable_group',
                        'config' => [
                            'rowFields' => [[
                                'name' => 'size',
                                'type' => 'choice',
                            ]],
                        ],
                    ],
                ],
            ]],
        ]);

        return AnswerKeys::of($definition, [
            'step' => $answers,
        ], static fn (string $type): bool => \in_array($type, ['choice', 'yes_no'], true));
    }
}
