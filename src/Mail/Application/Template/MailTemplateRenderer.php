<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Template;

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
     * {{#group}} … {{/group}}: repeated once per row of a repeatable group.
     */
    private const string LOOP = '/\{\{\s*#\s*([A-Za-z0-9_-]+)\s*\}\}(.*?)\{\{\s*\/\s*\1\s*\}\}/s';

    /**
     * @param array<string, string> $variables
     * @param array<string, list<array<string, string>>> $lists rows per repeatable group, each row field => text (plus "nr")
     */
    public function render(?string $text, array $variables, bool $html, array $lists = []): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        // Loops first: inside a loop, row fields (and "nr") take precedence over form-wide variables.
        $text = (string) preg_replace_callback(self::LOOP, function (array $match) use ($variables, $html, $lists): string {
            $rows = $lists[$match[1]] ?? [];

            return implode('', array_map(
                fn (array $row): string => $this->replace($match[2], [...$variables, ...$row], $html),
                $rows,
            ));
        }, $text);

        $rendered = $this->replace($text, $variables, $html);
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
        return (string) preg_replace_callback(self::VARIABLE, static function (array $match) use ($variables, $html): string {
            $value = $variables[$match[1]] ?? '';
            if (trim($value) === '') {
                $value = trim($match[2] ?? '');
            }

            return $html ? htmlspecialchars($value, \ENT_QUOTES | \ENT_HTML5) : $value;
        }, $text);
    }
}
