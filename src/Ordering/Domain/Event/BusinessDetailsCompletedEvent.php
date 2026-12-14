<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Event;

/**
 * The shop settings now hold every business detail an invoice needs; before this save one was missing. Dispatched
 * synchronously, before the settings are stored.
 *
 * @api
 * @experimental
 */
final readonly class BusinessDetailsCompletedEvent
{
}
