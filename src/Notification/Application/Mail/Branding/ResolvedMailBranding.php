<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Branding;

/**
 * @internal
 */
final readonly class ResolvedMailBranding
{
    public function __construct(
        public string $brandColor,
        public ?string $logoUrl,
        public ?string $footerText,
        public string $htmlTemplate,
        public string $textTemplate,
        /**
         * Design tokens of the mail (colors, font, radii); see MailBrandingResolver::THEME.
         *
         * @var array<string, string|int>
         */
        public array $theme = MailBrandingResolver::THEME,
    ) {
    }
}
