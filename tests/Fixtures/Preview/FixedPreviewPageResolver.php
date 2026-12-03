<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Fixtures\Preview;

use Sulu\Component\Webspace\Analyzer\Attributes\RequestAttributes;
use Sulu\Component\Webspace\Analyzer\RequestAnalyzer;
use Yiggle\FormWizardBundle\Submission\UserInterface\Preview\PreviewPage;
use Yiggle\FormWizardBundle\Submission\UserInterface\Preview\PreviewPageResolverInterface;

/**
 * Stands in for the Sulu webspace lookup, which needs a full Sulu website kernel.
 */
final readonly class FixedPreviewPageResolver implements PreviewPageResolverInterface
{
    public function __construct(
        private string $template,
    ) {
    }

    #[\Override]
    public function resolve(string $locale): PreviewPage
    {
        return new PreviewPage($this->template, [
            RequestAnalyzer::SULU_ATTRIBUTE => new RequestAttributes([
                'locale' => $locale,
            ]),
            'webspace' => 'example',
        ]);
    }
}
