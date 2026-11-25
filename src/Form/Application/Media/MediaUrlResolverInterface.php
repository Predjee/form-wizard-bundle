<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Media;

/**
 * Turns a media id an editor picked into a URL.
 *
 * @internal
 */
interface MediaUrlResolverInterface
{
    public function resolve(int $mediaId, string $locale): ?string;
}
