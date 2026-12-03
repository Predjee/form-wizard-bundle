<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Preview;

/**
 * The website page a form preview renders in: its Twig template and the request attributes that template needs.
 *
 * @internal
 */
final readonly class PreviewPage
{
    public function __construct(
        public string $template,
        /**
         * @var array<string, mixed>
         */
        public array $requestAttributes,
    ) {
    }
}
