<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Settings;

/**
 * One sentence saying how a settings section stands: an admin translation key (ICU message) and its parameters.
 *
 * @api
 */
final readonly class SettingsSummary
{
    /**
     * @param array<string, string|int> $parameters
     */
    public function __construct(
        public string $key,
        public array $parameters = [],
    ) {
    }
}
