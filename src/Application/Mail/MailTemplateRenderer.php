<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Mail;

/**
 * Replaces `{{name}}` and `{{name|fallback}}` variables in admin-written mail subjects and texts.
 * Admin text is never evaluated as a template; only known variables are replaced.
 */
final readonly class MailTemplateRenderer
{
    private const string VARIABLE = '/\{\{\s*([A-Za-z0-9_.-]+)\s*(?:\|([^{}]*))?\}\}/';

    /**
     * @param array<string, string> $variables
     */
    public function render(?string $text, array $variables, bool $html): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        $rendered = (string) preg_replace_callback(self::VARIABLE, static function (array $match) use ($variables, $html): string {
            $value = $variables[$match[1]] ?? '';
            if (trim($value) === '') {
                $value = trim($match[2] ?? '');
            }

            return $html ? htmlspecialchars($value, \ENT_QUOTES | \ENT_HTML5) : $value;
        }, $text);

        return $html ? $rendered : trim((string) preg_replace('/[\r\n]+/', ' ', $rendered));
    }
}
