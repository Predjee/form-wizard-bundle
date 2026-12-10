<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Provider;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

/**
 * Read access to forms and submissions for host code (reports, integrations, custom pages).
 * Inject this interface; it is the stable public API, the Doctrine repositories are not.
 *
 * @api
 * @use-only
 */
interface FormProviderInterface
{
    public function getForm(string $uuid): ?FormInterface;

    /**
     * @return list<FormInterface> ordered by title
     */
    public function getForms(bool $publishedOnly = false): array;

    public function getSubmission(string $reference): ?SubmissionInterface;

    /**
     * Newest first.
     *
     * @param list<SubmissionStatus> $statuses empty for every status
     * @return list<SubmissionInterface>
     */
    public function getSubmissions(string $formUuid, array $statuses = [], int $limit = 100, int $offset = 0): array;

    /**
     * @param list<SubmissionStatus> $statuses empty for every status
     */
    public function countSubmissions(string $formUuid, array $statuses = []): int;
}
