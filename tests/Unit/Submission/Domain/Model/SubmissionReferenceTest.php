<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Domain\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Submission\Domain\Model\SubmissionReference;

final class SubmissionReferenceTest extends TestCase
{
    public function testAGeneratedReferenceIsTwoGroupsWithoutLookAlikeCharacters(): void
    {
        for ($i = 0; $i < 200; ++$i) {
            self::assertMatchesRegularExpression('/^[2-9A-HJKMNP-TW-Z]{4}-[2-9A-HJKMNP-TW-Z]{4}$/', SubmissionReference::generate()->value);
        }
    }

    #[DataProvider('typedReferences')]
    public function testATypedReferenceIsRecognisedInAnyCaseWithOrWithoutTheDash(string $typed, ?string $expected): void
    {
        self::assertSame($expected, SubmissionReference::normalize($typed));
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function typedReferences(): iterable
    {
        yield 'as printed' => ['K7M4-Q2XP', 'K7M4-Q2XP'];
        yield 'lower case without dash' => [' k7m4q2xp ', 'K7M4-Q2XP'];
        yield 'with a space' => ['k7m4 q2xp', 'K7M4-Q2XP'];
        yield 'a look-alike character' => ['K7M4-Q2X0', null];
        yield 'too short' => ['K7M4', null];
        yield 'a name' => ['Annabell', null];
    }
}
