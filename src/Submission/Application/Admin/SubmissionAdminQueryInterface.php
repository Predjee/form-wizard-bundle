<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin;

use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Read queries behind the submissions views in the admin.
 *
 * @internal
 */
interface SubmissionAdminQueryInterface
{
    /**
     * Newest first. The search matches the reference or any answer as the editor reads it, e.g. an email address or a
     * name.
     *
     * @return array{items: list<SubmissionInterface>, total: int}
     */
    public function findPageForForm(string $formUuid, int $page, int $limit, ?string $search, SubmissionListFilter $filter = new SubmissionListFilter()): array;

    /**
     * How many submissions match the search under each filter, counted in one pass.
     *
     * @template K of array-key
     *
     * @param array<K, SubmissionListFilter> $filters
     *
     * @return array<K, int>
     */
    public function countsForForm(string $formUuid, ?string $search, array $filters): array;
}
