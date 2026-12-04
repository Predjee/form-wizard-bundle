<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Tax;

/**
 * A rate that applies from a date on, until a rate with a later date takes over.
 *
 * @internal
 */
final readonly class ScheduledTaxRate
{
    public function __construct(
        public int $rateBasisPoints,
        public \DateTimeImmutable $since,
        public string $source,
        public bool $setByAdministrator = false,
        public ?int $entryId = null,
    ) {
    }
}
