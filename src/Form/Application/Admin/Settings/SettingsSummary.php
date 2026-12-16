<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Settings;

/**
 * An admin translation key (ICU message) and its parameters. An `attention` key taking the same parameters puts a
 * warning on the form overview, so the overview and the tab's *Needs attention* mark come from one place.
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
