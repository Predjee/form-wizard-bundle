<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\HttpCache;

use Psr\Clock\ClockInterface;
use Sulu\Bundle\HttpCacheBundle\CacheLifetime\CacheLifetimeRequestStore;
use Symfony\Component\Clock\NativeClock;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityService;

/**
 * Keeps a shared cache from serving a form page past a time-based availability boundary, which no event announces
 * (ADR 018). Which responses are private is left to Symfony's session listener.
 *
 * @internal
 */
final readonly class WizardPageCacheLifetime
{
    public function __construct(
        private ?CacheLifetimeRequestStore $lifetimes = null,
        private ?CapacityService $capacity = null,
        private int $reservationMinutes = 30,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    public function limitTo(WizardFormInterface $form): void
    {
        $lifetime = $this->sharedLifetime($form);
        if ($lifetime !== null) {
            $this->lifetimes?->setCacheLifetime($lifetime);
        }
    }

    /**
     * Seconds a shared cache may keep the form's first view, or null when the form sets no limit.
     */
    public function sharedLifetime(WizardFormInterface $form): ?int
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
