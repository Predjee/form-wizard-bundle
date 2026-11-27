<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Shared\Application\Check;

/**
 * Outcome of one setup check; the message says what was found and, when it is not ok, how to fix it.
 *
 * @internal
 */
final readonly class CheckResult
{
    private function __construct(
        public string $label,
        public CheckStatus $status,
        public string $message,
    ) {
    }

    public static function ok(string $label, string $message): self
    {
        return new self($label, CheckStatus::Ok, $message);
    }

    public static function skipped(string $label, string $message): self
    {
        return new self($label, CheckStatus::Skipped, $message);
    }

    public static function warning(string $label, string $message): self
    {
        return new self($label, CheckStatus::Warning, $message);
    }

    public static function error(string $label, string $message): self
    {
        return new self($label, CheckStatus::Error, $message);
    }
}
