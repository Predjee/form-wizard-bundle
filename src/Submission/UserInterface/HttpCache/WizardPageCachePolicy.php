<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\HttpCache;

use Psr\Clock\ClockInterface;
use Sulu\Bundle\HttpCacheBundle\Cache\SuluHttpCache;
use Sulu\Bundle\HttpCacheBundle\CacheLifetime\CacheLifetimeRequestStore;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityService;

/**
 * What a page that mounts a wizard may send to a shared cache (ADR 018): only a visitor's first view of a form is
 * public, capped to the form's next availability boundary; anything carrying visitor state is private.
 *
 * @internal
 */
final readonly class WizardPageCachePolicy
{
    private const string MOUNTED = '_fw_wizard_mounted';

    private const string VISITOR_STATE = '_fw_wizard_visitor_state';

    public function __construct(
        private ?CacheLifetimeRequestStore $lifetimes = null,
        private ?CapacityService $capacity = null,
        private int $reservationMinutes = 30,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    /**
     * @param array<string, mixed> $viewData
     */
    public function mounted(Request $request, WizardFormInterface $form, array $viewData): void
    {
        $request->attributes->set(self::MOUNTED, true);
        if (($viewData['isCompleted'] ?? false) === true) {
            $request->attributes->set(self::VISITOR_STATE, true);
        }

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

    public function isPrivate(Request $request): bool
    {
        if (! $request->attributes->getBoolean(self::MOUNTED)) {
            return false;
        }

        // A query string can prefill answers or carry a return URL; a session can hold answers or a finished form.
        return ! $request->isMethodCacheable()
            || $request->headers->has('Turbo-Frame')
            || $request->query->count() > 0
            || $request->hasPreviousSession()
            || $request->attributes->getBoolean(self::VISITOR_STATE);
    }

    public function makePrivate(Response $response): Response
    {
        $response->setPrivate();
        $response->headers->removeCacheControlDirective('s-maxage');
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->remove(SuluHttpCache::HEADER_REVERSE_PROXY_TTL);

        return $response;
    }
}
