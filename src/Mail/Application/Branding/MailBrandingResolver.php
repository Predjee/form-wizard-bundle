<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Branding;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Form\Application\Mail\MailTemplateRegistry;
use Yiggle\FormWizardBundle\Form\Domain\Mail\MailBranding;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\MailLogoUrlResolverInterface;

/**
 * @internal Combines the bundle configuration with the overrides of a form.
 */
final readonly class MailBrandingResolver
{
    public const string DEFAULT_COLOR = '#0f172a';

    /**
     * Default design tokens of the mail template. Hosts set their own under yiggle_form_wizard.mail.theme,
     * so the mail follows their design system without overriding the template.
     */
    public const array THEME = [
        'text' => '#0f172a',
        'body' => '#475569',
        'muted' => '#64748b',
        'subtle' => '#94a3b8',
        'border' => '#e2e8f0',
        'border_strong' => '#cbd5e1',
        'background' => '#f8fafc',
        'surface' => '#ffffff',
        'on_brand' => '#ffffff',
        'font_family' => 'sans-serif',
        'radius_lg' => 16,
        'radius_md' => 10,
        'radius_sm' => 6,
    ];

    public function __construct(
        private MailTemplateRegistry $templates,
        #[Autowire(param: 'yiggle_form_wizard.mail.brand_color')]
        private string $brandColor = self::DEFAULT_COLOR,
        #[Autowire(param: 'yiggle_form_wizard.mail.logo_url')]
        private ?string $logoUrl = null,
        #[Autowire(param: 'yiggle_form_wizard.mail.footer_text')]
        private ?string $footerText = null,
        private ?MailLogoUrlResolverInterface $logoUrls = null,
        /**
         * @var array<string, mixed>
         */
        #[Autowire(param: 'yiggle_form_wizard.mail.theme')]
        private array $theme = [],
    ) {
    }

    /**
     * Configured tokens over the defaults. Values end up in style attributes, so only hex colors,
     * plain font names and whole pixel radii pass; anything else falls back to the default.
     *
     * @return array<string, string|int>
     */
    public function theme(): array
    {
        $theme = self::THEME;
        foreach ($this->theme as $key => $value) {
            if (\is_string($key) && self::themeTokenError($key, $value) === null) {
                $theme[$key] = $value;
            }
        }

        return $theme;
    }

    /**
     * Why a theme token is rejected, or null when it is valid. Shared with the configuration tree, so a wrong
     * token fails at container build time instead of silently falling back to the default.
     */
    public static function themeTokenError(string $key, mixed $value): ?string
    {
        if (! \array_key_exists($key, self::THEME)) {
            return \sprintf('unknown token "%s"; allowed: %s', $key, implode(', ', array_keys(self::THEME)));
        }

        return match (true) {
            $key === 'font_family' => \is_string($value) && preg_match('/^[A-Za-z0-9 ,\'"-]{1,120}$/D', $value) === 1
                ? null : '"font_family" must be a plain font list of at most 120 letters, digits, spaces, commas, quotes or dashes',
            str_starts_with($key, 'radius') => \is_int($value) && $value >= 0 && $value <= 40
                ? null : \sprintf('"%s" must be a whole number of pixels between 0 and 40', $key),
            default => \is_string($value) && preg_match(MailBranding::COLOR_PATTERN, $value) === 1
                ? null : \sprintf('"%s" must be a hex color like "#0f172a"', $key),
        };
    }

    /**
     * @param string|null $origin scheme and host the mail links to, e.g. "https://example.com"; needed for relative logo URLs
     */
    public function resolve(WizardFormInterface $form, ?string $origin, string $locale): ResolvedMailBranding
    {
        $own = $form->getMailSettings()->getMailBranding();
        $configColor = new MailBranding($this->brandColor)->brandColor ?? self::DEFAULT_COLOR;
        $logo = $own->logoMediaId !== null ? $this->logoUrls?->resolve($own->logoMediaId, $locale) : null;

        return new ResolvedMailBranding(
            $own->brandColor ?? $configColor,
            $this->absolute($logo ?? $this->logoUrl, $origin),
            $own->footerText ?? $this->footerText,
            $this->templates->html($own->template),
            $this->templates->text($own->template),
            $this->theme(),
        );
    }

    private function absolute(?string $url, ?string $origin): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $url) === 1) {
            return $url;
        }

        return $origin !== null && str_starts_with($url, '/') && ! str_starts_with($url, '//') ? $origin . $url : null;
    }
}
