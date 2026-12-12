<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Template;

/**
 * Replaces `{{name}}` and `{{name|fallback}}` variables in admin-written mail subjects and texts.
 * Admin text is never evaluated as a template; only known variables are replaced.
 *
 * @internal
 */
final readonly class MailTemplateRenderer
{
    private const string VARIABLE = '/\{\{\s*([A-Za-z0-9_.-]+)\s*(?:\|([^{}]*))?\}\}/';

    /**
     * A {{#group}} … {{/group}} loop (repeated once per row of a repeatable group) or a single variable, matched in
     * one pass so a replaced value is never scanned again: an answer that reads "{{other}}" stays text.
     */
    private const string TOKEN = '/\{\{\s*#\s*(?<loop>[A-Za-z0-9_-]+)\s*\}\}(?<body>.*?)\{\{\s*\/\s*\k<loop>\s*\}\}|\{\{\s*(?<name>[A-Za-z0-9_.-]+)\s*(?:\|(?<fallback>[^{}]*))?\}\}/s';

    /**
     * @param array<string, string> $variables
     * @param array<string, list<array<string, string>>> $lists rows per repeatable group, each row field => text (plus "nr")
     */
    public function render(?string $text, array $variables, bool $html, array $lists = []): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        $rendered = (string) preg_replace_callback(self::TOKEN, function (array $match) use ($variables, $html, $lists): string {
            if ($match['loop'] === null) {
                return $this->value($variables, (string) $match['name'], $match['fallback'], $html);
            }

            // Inside a loop, row fields (and "nr") take precedence over form-wide variables.
            return implode('', array_map(
                fn (array $row): string => $this->replace((string) $match['body'], [...$variables, ...$row], $html),
                $lists[$match['loop']] ?? [],
            ));
        }, $text, flags: \PREG_UNMATCHED_AS_NULL);

        if ($html) {
            // A loop around editor paragraphs leaves empty <p></p> pairs behind.
            return (string) preg_replace('#<p>(\s|&nbsp;)*</p>#i', '', $rendered);
        }

        return trim((string) preg_replace('/[\r\n]+/', ' ', $rendered));
    }

    /**
     * @param array<string, string> $variables
     */
    private function replace(string $text, array $variables, bool $html): string
    {
        return (string) preg_replace_callback(
            self::VARIABLE,
            fn (array $match): string => $this->value($variables, $match[1], $match[2] ?? null, $html),
            $text,
        );
    }

    /**
     * @param array<string, string> $variables
     */
    private function value(array $variables, string $name, ?string $fallback, bool $html): string
    {
        $value = $variables[$name] ?? '';
        if (trim($value) === '') {
            $value = trim($fallback ?? '');
        }

        return $html ? htmlspecialchars($value, \ENT_QUOTES | \ENT_HTML5) : $value;
    }
}
