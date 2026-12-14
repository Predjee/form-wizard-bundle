<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Code explains itself and the decision log explains why, so a comment never sends the reader to a decision record or
 * a ticket. Tickets are local-only, so no tracked file names one either.
 */
final class CommentReferencesTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../..';

    private const string DECISION_RECORD = '/\bADR[ -]?\d{3}\b/';

    private const string TICKET = '/\b(?:YH|FW)-\d{3,4}[a-z]?\b|docs\/tickets/';

    private const array CODE = ['src', 'assets', 'config', 'templates', 'tests', 'migrations'];

    /**
     * Released migrations are never edited (one migration per release), so their comments stay as shipped.
     */
    private const string RELEASED_MIGRATIONS = 'namespace Yiggle\FormWizardBundle\Migrations;';

    /**
     * Files that describe the commit convention, which puts the ticket in the subject's scope.
     */
    private const array TICKET_CONVENTION = ['CONTRIBUTING.md', 'CLAUDE.md', 'AGENTS.md'];

    public function testNoCommentPointsToADecisionRecordOrTicket(): void
    {
        $found = [];
        $finder = new Finder()->files()->in(array_map(static fn (string $dir): string => self::ROOT . '/' . $dir, self::CODE))
            ->name(['*.php', '*.js', '*.mjs', '*.css', '*.twig'])
            ->exclude(['node_modules', 'Fixtures/Migration'])
            ->notPath('Unit/Shared/CommentReferencesTest.php');
        foreach ($finder as $file) {
            $contents = $file->getContents();
            if (str_contains($contents, self::RELEASED_MIGRATIONS)) {
                continue;
            }
            foreach (self::comments($contents, $file->getExtension()) as $comment) {
                if (preg_match(self::DECISION_RECORD, $comment) === 1 || preg_match(self::TICKET, $comment) === 1) {
                    $found[] = substr($file->getPathname(), \strlen(self::ROOT) + 1) . ': ' . trim(strtok($comment, "\n") ?: $comment);
                }
            }
        }

        self::assertSame([], $found, 'Say the why in the comment itself, or leave it to the decision log.');
    }

    public function testNoTrackedFileNamesATicket(): void
    {
        $tracked = self::trackedFiles();
        if ($tracked === null) {
            self::markTestSkipped('Not a git checkout.');
        }

        $found = [];
        foreach ($tracked as $path) {
            if (str_starts_with($path, 'docs/tickets/') || \in_array($path, self::TICKET_CONVENTION, true) || str_ends_with($path, 'CommentReferencesTest.php')) {
                continue;
            }
            $contents = @file_get_contents(self::ROOT . '/' . $path);
            if (\is_string($contents) && preg_match(self::TICKET, $contents, $match) === 1) {
                $found[] = $path . ': ' . $match[0];
            }
        }

        self::assertSame([], $found, 'Tickets are local-only: name the change, not the ticket.');
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('sources')]
    public function testFindsCommentsOnly(string $source, string $extension, array $expected): void
    {
        self::assertSame($expected, array_map(trim(...), self::comments($source, $extension)));
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function sources(): iterable
    {
        yield 'php line and doc comments' => ["<?php\n// one\n/** two */\n\$a = 'ADR 001';\n", 'php', ['// one', '/** two */']];
        yield 'javascript' => ["const url = 'https://example.org'; // three\n/* four */\n", 'js', ['// three', '/* four */']];
        yield 'twig' => ["{# five #}<p>{{ text }}</p>\n", 'twig', ['{# five #}']];
        yield 'css' => ["/* six */ a { color: red; }\n", 'css', ['/* six */']];
    }

    /**
     * @return list<string>|null null outside a git checkout
     */
    private static function trackedFiles(): ?array
    {
        $git = proc_open(['git', 'ls-files', '-z'], [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, self::ROOT);
        if (! \is_resource($git)) {
            return null;
        }
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return proc_close($git) === 0 ? array_values(array_filter(explode("\0", $output))) : null;
    }

    /**
     * @return list<string>
     */
    private static function comments(string $source, string $extension): array
    {
        if ($extension === 'php') {
            return array_values(array_map(
                static fn (array $token): string => $token[1],
                array_filter(token_get_all($source), static fn (mixed $token): bool => \is_array($token) && \in_array($token[0], [\T_COMMENT, \T_DOC_COMMENT], true)),
            ));
        }

        $pattern = match ($extension) {
            'twig' => '/\{#.*?#\}/s',
            'css' => '/\/\*.*?\*\//s',
            // A `//` right after a colon is a URL inside a string, not a comment.
            default => '/(?<![:\'"\w])\/\/[^\n]*|\/\*.*?\*\//s',
        };
        preg_match_all($pattern, $source, $matches);

        return $matches[0];
    }
}
