<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

/**
 * So a change reaches visitors before the page's cache lifetime ends.
 *
 * @internal
 */
interface FormPageCacheInvalidatorInterface
{
    public function invalidate(string $formUuid): void;
}
