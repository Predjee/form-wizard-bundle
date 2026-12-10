<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Security\CaptchaVerifierInterface;

/**
 * @internal
 */
final class CaptchaExtension extends AbstractExtension
{
    public function __construct(
        private readonly ?CaptchaVerifierInterface $captcha = null,
    ) {
    }

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('hive_captcha', $this->captcha(...)),
        ];
    }

    /**
     * @return array{template: string, site_key: string}|null
     */
    public function captcha(mixed $wizard): ?array
    {
        if ($this->captcha === null || ! $wizard instanceof FormInterface || ! $wizard->isCaptchaEnabled()) {
            return null;
        }

        return [
            'template' => $this->captcha->widgetTemplate(),
            'site_key' => $this->captcha->siteKey(),
        ];
    }
}
