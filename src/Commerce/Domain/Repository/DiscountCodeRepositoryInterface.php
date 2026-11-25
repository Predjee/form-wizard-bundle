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
     * Writes a new or changed code.
     */
    public function save(DiscountCode $code): void;

    public function remove(DiscountCode $code): void;

    public function findByUuid(string $uuid): ?DiscountCode;

    public function findByCode(string $code): ?DiscountCode;

    /**
     * Newest first; `$search` matches part of the normalized code.
     *
     * @return array{items: list<DiscountCode>, total: int}
     */
    public function findPage(int $page, int $limit, ?string $search): array;

    /**
     * Counts one use, atomically and only while the code has uses left.
     *
     * @return bool false when the code is unknown or used up
     */
    public function recordUse(string $code): bool;
}
