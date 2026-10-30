<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Mail;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Application\Contract\MailLogoUrlResolverInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Notification\MailBranding;

/**
 * @internal Combines the bundle configuration with the overrides of a form.
 */
final readonly class MailBrandingResolver
{
    public const string DEFAULT_COLOR = '#0f172a';

    public function __construct(
        private MailTemplateRegistry $templates,
        #[Autowire(param: 'yiggle_form_wizard.mail.brand_color')]
        private string $brandColor = self::DEFAULT_COLOR,
        #[Autowire(param: 'yiggle_form_wizard.mail.logo_url')]
        private ?string $logoUrl = null,
        #[Autowire(param: 'yiggle_form_wizard.mail.footer_text')]
        private ?string $footerText = null,
        private ?MailLogoUrlResolverInterface $logoUrls = null,
    ) {
    }

    /**
     * @param string|null $origin scheme and host the mail links to, e.g. "https://example.com"; needed for relative logo URLs
     */
    public function resolve(WizardFormInterface $form, ?string $origin, string $locale): ResolvedMailBranding
    {
        $own = $form->getMailBranding();
        $configColor = new MailBranding($this->brandColor)->brandColor ?? self::DEFAULT_COLOR;
        $logo = $own->logoMediaId !== null ? $this->logoUrls?->resolve($own->logoMediaId, $locale) : null;

        return new ResolvedMailBranding(
            $own->brandColor ?? $configColor,
            $this->absolute($logo ?? $this->logoUrl, $origin),
            $own->footerText ?? $this->footerText,
            $this->templates->html($own->template),
            $this->templates->text($own->template),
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
