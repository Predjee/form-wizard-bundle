<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Application;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\Hive\Discount\Domain\Model\AppliedDiscount;
use Yiggle\Hive\Discount\Domain\Repository\DiscountCodeRepositoryInterface;
use Yiggle\Hive\Submission\Application\Flow\SubmittedDataRejected;

/**
 * Held while the payment is open, like places on a form with a maximum, so two visitors paying at the same moment
 * cannot both get it. Shared codes are not held.
 *
 * @internal
 */
final readonly class DiscountCodeHolds
{
    public function __construct(
        private DiscountCodeRepositoryInterface $codes,
        private DiscountHolderInterface $holder,
        #[Autowire(param: 'yiggle_hive.capacity.reservation_minutes')]
        private int $reservationMinutes = 30,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    /**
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
     * Also a retry after the hold was released.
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
