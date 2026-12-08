<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Settings;

/**
 * One sentence saying how a settings section stands: an admin translation key (ICU message) and its parameters.
 * A summary that names an `attention` key (an admin translation key taking the same parameters) puts that warning
 * on the form overview, so the overview and the tab's *Needs attention* mark come from one place.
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
        public ?string $attention = null,
    ) {
    }
}
