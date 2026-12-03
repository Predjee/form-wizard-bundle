<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

/**
 * Drops cached website pages that show a form, so a change reaches visitors before the page's cache lifetime ends.
 *
 * @internal
 */
interface FormPageCacheInvalidatorInterface
{
    public function invalidate(string $formUuid): void;
}
