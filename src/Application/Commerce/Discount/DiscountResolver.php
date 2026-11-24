<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Commerce\Discount;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Yiggle\FormWizardBundle\Application\Commerce\Contract\DiscountCodeRepositoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Model\Discount\AppliedDiscount;

/**
 * Finds the discount in submitted data: the snapshot a stored submission carries, or the code the visitor
 * typed while filling in the form. Keys start with "fw:" so they never collide with editor field names.
 *
 * @internal
 */
final readonly class DiscountResolver
{
    public const string CODE_FIELD = 'fw:discount_code';

    public const string SNAPSHOT = 'fw:discount';

    public function __construct(
        private ?DiscountCodeRepositoryInterface $codes = null,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    /**
     * @param array<string, mixed> $submittedData answers per step
     */
    public function resolve(WizardFormInterface $form, array $submittedData): ?AppliedDiscount
    {
        if (! $form->getPaymentSettings()->isDiscountCodesEnabled()) {
            return null;
        }

        foreach ($submittedData as $stepData) {
            if (! \is_array($stepData)) {
                continue;
            }
            if (\array_key_exists(self::SNAPSHOT, $stepData)) {
                return AppliedDiscount::fromArray($stepData[self::SNAPSHOT]);
            }
            if (\is_string($stepData[self::CODE_FIELD] ?? null) && trim($stepData[self::CODE_FIELD]) !== '') {
                return $this->usable($form, $stepData[self::CODE_FIELD]);
            }
        }

        return null;
    }

    public function usable(WizardFormInterface $form, string $code): ?AppliedDiscount
    {
        $discount = $this->codes?->findByCode($code);
        $now = $this->clock->now();

        return $discount !== null && $discount->isUsableFor($form->getUuid(), \DateTimeImmutable::createFromInterface($now)) ? $discount->toApplied() : null;
    }

    /**
     * Replaces the typed code by the discount it gave, so the stored submission keeps its receipt.
     *
     * @param array<string, array<string, mixed>> $submittedData
     * @return array<string, array<string, mixed>>
     */
    public function snapshot(WizardFormInterface $form, array $submittedData): array
    {
        $discount = $this->resolve($form, $submittedData);
        foreach ($submittedData as $stepUuid => $stepData) {
            if (\array_key_exists(self::CODE_FIELD, $stepData)) {
                unset($submittedData[$stepUuid][self::CODE_FIELD]);
                if ($discount !== null) {
                    $submittedData[$stepUuid][self::SNAPSHOT] = $discount->toArray();
                }
            }
        }

        return $submittedData;
    }
}
