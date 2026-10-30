<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Contract;

/**
 * Turns a media id an editor picked into a URL.
 */
interface MediaUrlResolverInterface
{
    public function resolve(int $mediaId, string $locale): ?string;
}
