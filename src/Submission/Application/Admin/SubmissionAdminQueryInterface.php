<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Read queries behind the submissions views in the admin.
 *
 * @internal
 */
interface SubmissionAdminQueryInterface
{
    /**
     * Newest first. The search matches the reference or any answer, e.g. an email address or a name.
     *
     * @return array{items: list<WizardSubmissionInterface>, total: int}
     */
    public function findPageForForm(string $formUuid, int $page, int $limit, ?string $search, SubmissionListFilter $filter = new SubmissionListFilter()): array;

    public function countForForm(string $formUuid, ?string $search, SubmissionListFilter $filter): int;
}
