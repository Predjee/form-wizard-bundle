<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Repository;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;

/**
 * @internal
 */
interface DiscountCodeRepositoryInterface
{
    /**
     * Registers a new code without writing it; the caller flushes (the admin through Sulu's flush middleware).
     */
    public function add(DiscountCode $code): void;

    /**
     * Marks the code for removal without writing; the caller flushes.
     */
    public function remove(DiscountCode $code): void;

    public function findByUuid(string $uuid): ?DiscountCode;

    public function findByCode(string $code): ?DiscountCode;

    /**
     * Newest first; `$search` matches part of the normalized code. Without `$seriesUuid` only codes outside a series.
     * Codes limited to one of `$deniedForms` are left out.
     *
     * @param list<string> $deniedForms
     * @return array{items: list<DiscountCode>, total: int}
     */
    public function findPage(int $page, int $limit, ?string $search, ?string $seriesUuid = null, array $deniedForms = []): array;

    /**
     * Codes and used codes per series.
     *
     * @param list<string> $seriesUuids
     * @return array<string, array{total: int, used: int}>
     */
    public function usageBySeries(array $seriesUuids): array;

    /**
     * Every code of a series in the order they were made, without loading them all at once.
     *
     * @return iterable<DiscountCode>
     */
    public function iterateSeries(string $seriesUuid): iterable;

    /**
     * Deletes every code of a series at once.
     */
    public function removeSeriesCodes(string $seriesUuid): void;

    /**
     * The codes among `$codes` that already exist.
     *
     * @param list<string> $codes normalized codes
     * @return list<string>
     */
    public function existingCodes(array $codes): array;

    /**
     * Counts one use, atomically and only while the code has uses left, and ends any hold on it.
     *
     * @return bool false when the code is unknown or used up
     */
    public function recordUse(string $code, string $submissionUuid): bool;

    /**
     * Holds an unused code for `$holder` until `$until`, atomically: fails while another holder's hold lasts.
     * Holding again as the same holder extends the hold.
     */
    public function hold(string $code, string $holder, \DateTimeImmutable $until, \DateTimeImmutable $now): bool;

    /**
     * Ends the hold of `$holder`; a hold taken over by someone else stays.
     */
    public function release(string $code, string $holder): void;
}
