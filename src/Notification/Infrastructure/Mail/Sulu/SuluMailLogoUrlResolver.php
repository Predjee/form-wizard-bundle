<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Infrastructure\Mail\Sulu;

use Sulu\Bundle\MediaBundle\Media\Manager\MediaManagerInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\MailLogoUrlResolverInterface;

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
