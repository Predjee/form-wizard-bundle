<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Mail;

/**
 * @internal
 */
final readonly class StatusMail
{
    public const int DEFAULT_AFTER_HOURS = 24;

    public const int MAX_AFTER_HOURS = 720;

    public function __construct(
        public bool $enabled = false,
        public ?string $subject = null,
        public ?string $text = null,
        public int $afterHours = self::DEFAULT_AFTER_HOURS,
    ) {
        if ($afterHours < 1 || $afterHours > self::MAX_AFTER_HOURS) {
            throw new \InvalidArgumentException(sprintf('The reminder delay must be between 1 and %d hours.', self::MAX_AFTER_HOURS));
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $afterHours = $data['afterHours'] ?? self::DEFAULT_AFTER_HOURS;

        return new self(
            ($data['enabled'] ?? false) === true,
            \is_string($data['subject'] ?? null) && $data['subject'] !== '' ? $data['subject'] : null,
            \is_string($data['text'] ?? null) && $data['text'] !== '' ? $data['text'] : null,
            \is_int($afterHours) ? $afterHours : self::DEFAULT_AFTER_HOURS,
        );
    }

    /**
     * @return array{enabled: bool, subject: string|null, text: string|null, afterHours: int}
     */
    public function toArray(): array
    {
        return [
            'enabled' => $this->enabled,
            'subject' => $this->subject,
            'text' => $this->text,
            'afterHours' => $this->afterHours,
        ];
    }
}
