<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Media;

/**
 * @internal
 */
interface MediaUrlResolverInterface
{
    public function resolve(int $mediaId, string $locale): ?string;
}
