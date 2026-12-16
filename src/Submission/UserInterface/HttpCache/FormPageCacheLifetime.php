<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\HttpCache;

use Psr\Clock\ClockInterface;
use Sulu\Bundle\HttpCacheBundle\CacheLifetime\CacheLifetimeRequestStore;
use Symfony\Component\Clock\NativeClock;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;

/**
 * A time-based availability boundary has no event to announce it. Which responses are private is left to Symfony's
 * session listener.
 *
 * @internal
 */
final readonly class FormPageCacheLifetime
{
    public function __construct(
        private ?CacheLifetimeRequestStore $lifetimes = null,
        private ?CapacityService $capacity = null,
        private int $reservationMinutes = 30,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    public function limitTo(FormInterface $form): void
    {
        $lifetime = $this->sharedLifetime($form);
        if ($lifetime !== null) {
            $this->lifetimes?->setCacheLifetime($lifetime);
        }
    }

    /**
     * Null when the form sets no limit.
     */
    public function sharedLifetime(FormInterface $form): ?int
    {
        $lifetime = null;

        $openUntil = $form->getAvailabilitySettings()->getOpenUntil();
        $secondsLeft = $openUntil !== null ? $openUntil->getTimestamp() - $this->clock->now()->getTimestamp() : 0;
        if ($secondsLeft > 0) {
            $lifetime = $secondsLeft;
        }

        // Places free up when a reservation expires and fill up with every submission; no event marks either.
        if ($this->capacity?->limitsPlaces($form) === true) {
            $lifetime = min($lifetime ?? PHP_INT_MAX, $this->reservationMinutes * 60);
        }

        return $lifetime;
    }
}
