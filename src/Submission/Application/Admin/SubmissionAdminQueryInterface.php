<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin;

use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * @internal
 */
interface SubmissionAdminQueryInterface
{
    /**
     * The search matches the reference or any answer as the editor reads it, such as an email address or a name.
     *
     * @return array{items: list<SubmissionInterface>, total: int}
     */
    public function findPageForForm(string $formUuid, int $page, int $limit, ?string $search, SubmissionListFilter $filter = new SubmissionListFilter()): array;

    /**
     * In one pass.
     *
     * @template K of array-key
     * @param array<K, SubmissionListFilter> $filters
     * @return array<K, int>
     */
    public function countsForForm(string $formUuid, ?string $search, array $filters): array;
}
