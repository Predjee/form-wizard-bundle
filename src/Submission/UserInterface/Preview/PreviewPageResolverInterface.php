<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Preview;

/**
 * @internal
 */
interface PreviewPageResolverInterface
{
    /**
     * Null when there is no website page to render in; the preview then uses the stand-alone page.
     */
    public function resolve(string $locale): ?PreviewPage;
}
