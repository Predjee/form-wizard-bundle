<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Discount;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\AppliedDiscount;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Flow\SubmittedDataRejected;

/**
 * A single-use code is held for the visitor while their payment is open, the way places on a form with a maximum are
 * held, so two visitors paying at the same moment cannot both get the discount. Shared codes are not held.
 *
 * @internal
 */
final readonly class DiscountCodeHolds
{
    public function __construct(
        private DiscountCodeRepositoryInterface $codes,
        private DiscountHolderInterface $holder,
        #[Autowire(param: 'yiggle_form_wizard.capacity.reservation_minutes')]
        private int $reservationMinutes = 30,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    /**
     * Holds the single-use code in the discount snapshot for the current visitor and records them on the snapshot.
     *
     * @param array<string, array<string, mixed>> $submittedData
     * @return array<string, array<string, mixed>>
     * @throws SubmittedDataRejected when another visitor holds or used the code
     */
    public function hold(array $submittedData): array
    {
        foreach ($submittedData as $stepUuid => $stepData) {
            $discount = AppliedDiscount::fromArray($stepData[DiscountResolver::SNAPSHOT] ?? null);
            if ($discount === null) {
                continue;
            }
            if ($this->codes->findByCode($discount->code)?->isSingleUse() !== true) {
                return $submittedData;
            }

            $holder = $this->holder->id();
            if (! $this->holdFor($discount->code, $holder)) {
                throw new SubmittedDataRejected(DiscountResolver::INVALID_MESSAGE);
            }
            $submittedData[$stepUuid][DiscountResolver::SNAPSHOT] = $discount->heldBy($holder)->toArray();

            return $submittedData;
        }

        return $submittedData;
    }

    /**
     * Extends the hold for a payment that starts, also a retry after the hold was released.
     *
     * @param array<array-key, mixed> $submissionData
     * @throws DiscountCodeTaken
     */
    public function renew(array $submissionData): void
    {
        $discount = $this->held($submissionData);
        if ($discount !== null && ! $this->holdFor($discount->code, (string) $discount->hold)) {
            throw new DiscountCodeTaken($discount->code);
        }
    }

    /**
     * Frees the code of a failed or expired payment for other visitors.
     *
     * @param array<array-key, mixed> $submissionData
     */
    public function release(array $submissionData): void
    {
        $discount = $this->held($submissionData);
        if ($discount !== null) {
            $this->codes->release($discount->code, (string) $discount->hold);
        }
    }

    private function holdFor(string $code, string $holder): bool
    {
        $now = \DateTimeImmutable::createFromInterface($this->clock->now());

        return $this->codes->hold($code, $holder, $now->modify(\sprintf('+%d minutes', $this->reservationMinutes)), $now);
    }

    /**
     * @param array<array-key, mixed> $submissionData
     */
    private function held(array $submissionData): ?AppliedDiscount
    {
        foreach ($submissionData as $stepData) {
            $discount = \is_array($stepData) ? AppliedDiscount::fromArray($stepData[DiscountResolver::SNAPSHOT] ?? null) : null;
            if ($discount !== null) {
                return $discount->hold !== null ? $discount : null;
            }
        }

        return null;
    }
}
