<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Contract;

/**
 * Turns the logo an editor picked (a media id) into a URL; relative URLs are made absolute by the caller.
 */
interface MailLogoUrlResolverInterface
{
    public function resolve(int $mediaId, string $locale): ?string;
}
