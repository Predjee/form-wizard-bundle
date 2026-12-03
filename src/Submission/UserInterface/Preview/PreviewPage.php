<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Preview;

use Sulu\Component\Webspace\Analyzer\Attributes\RequestAttributes;

/**
 * The website page a form preview renders in: its Twig template and the Sulu request context that template needs.
 *
 * @internal
 */
final readonly class PreviewPage
{
    public function __construct(
        public string $template,
        public string $webspaceKey,
        public RequestAttributes $suluAttributes,
    ) {
    }
}
