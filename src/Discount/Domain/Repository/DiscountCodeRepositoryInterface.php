<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Domain\Repository;

use Yiggle\Hive\Discount\Domain\Model\DiscountCode;

/**
 * @internal
 */
interface DiscountCodeRepositoryInterface
{
    /**
     * The caller flushes.
     */
    public function add(DiscountCode $code): void;

    /**
     * The caller flushes.
     */
    public function remove(DiscountCode $code): void;

    public function findByUuid(string $uuid): ?DiscountCode;

    public function findByCode(string $code): ?DiscountCode;

    /**
     * Newest first. Without `$seriesUuid` only codes outside a series; codes limited to one of `$deniedForms` are left
     * out.
     *
     * @param list<string> $deniedForms
     * @return array{items: list<DiscountCode>, total: int}
     */
    public function findPage(int $page, int $limit, ?string $search, ?string $seriesUuid = null, array $deniedForms = []): array;

    /**
     * @param list<string> $seriesUuids
     * @return array<string, array{total: int, used: int}>
     */
    public function usageBySeries(array $seriesUuids): array;

    /**
     * Without loading them all at once.
     *
     * @return iterable<DiscountCode>
     */
    public function iterateSeries(string $seriesUuid): iterable;

    public function removeSeriesCodes(string $seriesUuid): void;

    /**
     * @param list<string> $codes normalized codes
     * @return list<string>
     */
    public function existingCodes(array $codes): array;

    /**
     * Atomic and only while uses are left; ends any hold.
     *
     * @return bool false when the code is unknown or used up
     */
    public function recordUse(string $code, string $submissionUuid): bool;

    /**
     * Atomic: fails while another holder's hold lasts. The same holder holding again extends it.
     */
    public function hold(string $code, string $holder, \DateTimeImmutable $until, \DateTimeImmutable $now): bool;

    /**
     * A hold taken over by someone else stays.
     */
    public function release(string $code, string $holder): void;
}
