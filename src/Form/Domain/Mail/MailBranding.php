<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Mail;

/**
 * Per-form overrides of the mail look; null means "use the bundle configuration".
 *
 * @internal
 */
final readonly class MailBranding
{
    public const string COLOR_PATTERN = '/^#[0-9a-fA-F]{6}$/D';

    public ?string $brandColor;

    public function __construct(
        ?string $brandColor = null,
        public ?int $logoMediaId = null,
        public ?string $footerText = null,
        public ?string $template = null,
    ) {
        // The color ends up in a style attribute, so anything but a hex color is dropped.
        $this->brandColor = $brandColor !== null && preg_match(self::COLOR_PATTERN, $brandColor) === 1 ? strtolower($brandColor) : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $text = static fn (mixed $value): ?string => \is_string($value) && trim($value) !== '' ? $value : null;

        return new self(
            $text($data['brandColor'] ?? null),
            \is_int($data['logoMediaId'] ?? null) ? $data['logoMediaId'] : null,
            $text($data['footerText'] ?? null),
            $text($data['template'] ?? null),
        );
    }

    /**
     * @return array{brandColor: string|null, logoMediaId: int|null, footerText: string|null, template: string|null}
     */
    public function toArray(): array
    {
        return [
            'brandColor' => $this->brandColor,
            'logoMediaId' => $this->logoMediaId,
            'footerText' => $this->footerText,
            'template' => $this->template,
        ];
    }
}
