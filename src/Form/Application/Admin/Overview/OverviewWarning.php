<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Overview;

/**
 * Something on a form the editor can act on: an `admin` translation key and its parameters, plus the tab (and
 * settings section) where it is fixed.
 *
 * @internal
 */
final readonly class OverviewWarning
{
    /**
     * @param array<string, string|int> $parameters
     */
    public function __construct(
        public string $key,
        public string $tab,
        public ?string $section = null,
        public array $parameters = [],
    ) {
    }

    /**
     * @return array{key: string, tab: string, section: string|null, parameters: object}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'tab' => $this->tab,
            'section' => $this->section,
            'parameters' => (object) $this->parameters,
        ];
    }
}
