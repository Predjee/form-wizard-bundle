<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\UserInterface\Discount;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountResolver;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\AppliedDiscount;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Security\AttemptLimiter;

/**
 * Checks codes a visitor types. Every path that reveals whether a code works (step validation and the live
 * receipt) goes through here, so unknown codes count against the visitor's IP address everywhere. Checking the
 * same unknown code again (the receipt refreshes on every change) counts once.
 *
 * @internal
 */
final readonly class DiscountCodeCheck
{
    private const string BUCKET = 'discount';

    private const string LAST_MISS = 'yiggle_fw_discount_miss_';

    public function __construct(
        private DiscountResolver $discounts,
        private AttemptLimiter $limiter,
        private RequestStack $requestStack,
        #[Autowire(param: 'yiggle_form_wizard.spam_protection.max_discount_attempts')]
        private int $maxAttempts = 10,
        #[Autowire(param: 'yiggle_form_wizard.spam_protection.interval')]
        private int $interval = 3600,
    ) {
    }

    public function isLimited(): bool
    {
        return $this->limiter->isExhausted(self::BUCKET, $this->client(), $this->maxAttempts);
    }

    /**
     * The discount the code gives, or null for an unknown, expired or used-up code (which counts as a miss).
     */
    public function usable(WizardFormInterface $form, string $code): ?AppliedDiscount
    {
        $session = $this->requestStack->getCurrentRequest()?->hasSession() === true ? $this->requestStack->getSession() : null;
        $key = self::LAST_MISS . $form->getUuid();
        $normalized = mb_strtolower(trim($code));
        if ($session !== null && $session->get($key) === $normalized) {
            return $this->discounts->usable($form, $code);
        }

        // The attempt is taken before the lookup, so parallel guesses cannot all pass on the same count.
        if (! $this->limiter->attempt(self::BUCKET, $this->client(), $this->maxAttempts, $this->interval)) {
            return null;
        }

        $discount = $this->discounts->usable($form, $code);
        if ($discount === null) {
            $session?->set($key, $normalized);
        } elseif ($this->maxAttempts > 0) {
            $this->limiter->refund(self::BUCKET, $this->client());
        }

        return $discount;
    }

    /**
     * Posted step data for a preview: a posted snapshot is never trusted and a code only stays when it works.
     *
     * @param array<array-key, mixed> $postData
     * @return array<array-key, mixed>
     */
    public function withoutRejectedCodes(WizardFormInterface $form, array $postData): array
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
        return (string) $this->requestStack->getCurrentRequest()?->getClientIp();
    }
}
