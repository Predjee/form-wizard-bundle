<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu;

use Sulu\Bundle\MediaBundle\Media\Manager\MediaManagerInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\MailLogoUrlResolverInterface;

/**
 * @internal
 */
final readonly class SuluMailLogoUrlResolver implements MailLogoUrlResolverInterface
{
    public function __construct(
        private MediaManagerInterface $mediaManager,
    ) {
    }

    public function resolve(int $mediaId, string $locale): ?string
    {
        try {
            $url = $this->mediaManager->getById($mediaId, $locale)->getUrl();
        } catch (\Throwable) {
            // A deleted logo must not stop the mail.
            return null;
        }

        return \is_string($url) && $url !== '' ? $url : null;
    }
}
