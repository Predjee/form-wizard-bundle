<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

/**
 * A button inside a pane section that posts to an admin route. The route must be one its contributor lists in
 * `actionRoutes()`; the endpoint itself still checks permission and per-form access. With a `dialog`, the button opens
 * the admin dialog registered under that name for the endpoint instead of posting at once.
 *
 * @internal
 */
final readonly class SectionAction
{
    /**
     * @param array<string, string> $parameters route parameters
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $route,
        public array $parameters = [],
        public SectionActionTone $tone = SectionActionTone::Default,
        public ?string $dialog = null,
    ) {
    }
}
