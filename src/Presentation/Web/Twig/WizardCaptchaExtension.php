<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Presentation\Web\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Yiggle\FormWizardBundle\Application\Contract\CaptchaVerifierInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;

/**
 * @internal
 */
final class WizardCaptchaExtension extends AbstractExtension
{
    public function __construct(
        private readonly ?CaptchaVerifierInterface $captcha = null,
    ) {
    }

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('yw_captcha', $this->captcha(...)),
        ];
    }

    /**
     * @return array{template: string, site_key: string}|null
     */
    public function captcha(mixed $wizard): ?array
    {
        if ($this->captcha === null || ! $wizard instanceof WizardFormInterface || ! $wizard->isCaptchaEnabled()) {
            return null;
        }

        return [
            'template' => $this->captcha->widgetTemplate(),
            'site_key' => $this->captcha->siteKey(),
        ];
    }
}
