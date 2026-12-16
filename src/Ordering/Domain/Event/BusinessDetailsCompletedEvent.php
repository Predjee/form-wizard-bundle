<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Event;

/**
 * Before this save one was missing. Dispatched synchronously, before the settings are stored.
 *
 * @api
 */
final readonly class BusinessDetailsCompletedEvent
{
}
