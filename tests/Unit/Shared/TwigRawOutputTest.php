<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Unescaped output in a template is an XSS sink (ADR 006, FW-982): rich text goes through `sanitize_html`, and every
 * `|raw` needs a reviewed entry here.
 */
final class TwigRawOutputTest extends TestCase
{
    private const string UNESCAPED_OUTPUT = '/\|\s*raw\b|\{%-?\s*autoescape\s+false\b/';

    /**
     * Template path => unescaped lines, each with the reason it is safe.
     */
    private const array ALLOWLIST = [
        'submission/form/wizard_theme.html.twig' => [
            // help_html is only set by ConsentFieldTypeHandler, which builds the link with htmlspecialchars().
            '{{- help|trans(help_translation_parameters, translation_domain)|raw -}}',
        ],
    ];

    public function testEveryUnescapedOutputIsAllowlisted(): void
    {
        $found = [];
        foreach (new Finder()->files()->in(\dirname(__DIR__, 3) . '/templates')->name('*.twig') as $template) {
            foreach (self::unescapedLines($template->getContents()) as $line) {
                $found[$template->getRelativePathname()][] = $line;
            }
        }

        ksort($found);
        self::assertSame(self::ALLOWLIST, $found, 'Use sanitize_html for rich text, or review the new |raw and allowlist it.');
    }

    #[DataProvider('templates')]
    public function testDetectsUnescapedOutput(string $template, bool $unescaped): void
    {
        self::assertSame($unescaped, self::unescapedLines($template) !== []);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function templates(): iterable
    {
        yield 'raw filter' => ['<p>{{ text|raw }}</p>', true];
        yield 'raw filter with spaces' => ['<p>{{ text | raw }}</p>', true];
        yield 'autoescape off' => ['{% autoescape false %}{{ text }}{% endautoescape %}', true];
        yield 'escaped' => ['<p>{{ text }}</p>', false];
        yield 'sanitized' => ["<p>{{ text|sanitize_html('yiggle_form_wizard.admin_html') }}</p>", false];
        yield 'other filter starting with raw' => ['{{ text|rawurlencode }}', false];
    }

    /**
     * @return list<string>
     */
    private static function unescapedLines(string $template): array
    {
        return array_values(array_map(
            trim(...),
            preg_grep(self::UNESCAPED_OUTPUT, explode("\n", $template)) ?: [],
        ));
    }
}
