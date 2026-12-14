<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\UserInterface;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Yiggle\Hive\Discount\Application\DiscountResolver;
use Yiggle\Hive\Discount\Domain\Model\AppliedDiscount;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Shared\Application\RateLimit\RateLimitPolicy;

/**
 * Checks codes a visitor types. Every path that reveals whether a code works (step validation and the live
 * receipt) goes through here, so every code checked counts against the visitor's IP address everywhere. Checking
 * the same code again (the receipt refreshes on every change) counts once.
 *
 * @internal
 */
final readonly class DiscountCodeCheck
{
    public const string LIMITER = 'yiggle_hive.rate_limit.discount_codes';

    private const string LAST_CHECKED = 'yiggle_hive_discount_checked_';

    public function __construct(
        private DiscountResolver $discounts,
        #[Autowire(service: self::LIMITER)]
        private RateLimiterFactoryInterface $limiter,
        private RequestStack $requestStack,
    ) {
    }

    public function isLimited(): bool
    {
        return $this->limiter->create($this->client())->consume(0)->getRemainingTokens() <= 0;
    }

    /**
     * The discount the code gives, or null for an unknown, expired or used-up code (which counts as a miss).
     */
    public function usable(FormInterface $form, string $code): ?AppliedDiscount
    {
        $session = $this->requestStack->getCurrentRequest()?->hasSession() === true ? $this->requestStack->getSession() : null;
        $key = self::LAST_CHECKED . $form->getUuid();
        $normalized = mb_strtolower(trim($code));
        if ($session !== null && $session->get($key) === $normalized) {
            return $this->discounts->usable($form, $code);
        }

        // The attempt is taken before the lookup, so parallel guesses cannot all pass on the same count.
        if (! $this->limiter->create($this->client())->consume()->isAccepted()) {
            return null;
        }
        $session?->set($key, $normalized);

        return $this->discounts->usable($form, $code);
    }

    /**
     * Posted step data for a preview: a posted snapshot is never trusted and a code only stays when it works.
     *
     * @param array<array-key, mixed> $postData
     * @return array<array-key, mixed>
     */
    public function withoutRejectedCodes(FormInterface $form, array $postData): array
    {
        foreach ($postData as $stepUuid => $stepData) {
            if (! \is_array($stepData)) {
                continue;
            }
            unset($postData[$stepUuid][DiscountResolver::SNAPSHOT]);

            $code = $stepData[DiscountResolver::CODE_FIELD] ?? null;
            if (\is_string($code) && trim($code) !== '' && ($this->isLimited() || $this->usable($form, $code) === null)) {
                unset($postData[$stepUuid][DiscountResolver::CODE_FIELD]);
            }
        }

        return $postData;
    }

    private function client(): string
    {
        return RateLimitPolicy::key((string) $this->requestStack->getCurrentRequest()?->getClientIp());
    }
}
