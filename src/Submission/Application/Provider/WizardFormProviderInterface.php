<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Provider;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Read access to forms and submissions for host code (reports, integrations, custom pages).
 * Inject this interface; it is the stable public API, the Doctrine repositories are not.
 *
 * @api
 * @use-only
 */
interface WizardFormProviderInterface
{
    public function getForm(string $uuid): ?WizardFormInterface;

    /**
     * @return list<WizardFormInterface> ordered by title
     */
    public function getForms(bool $publishedOnly = false): array;

    public function getSubmission(string $reference): ?WizardSubmissionInterface;

    /**
     * Newest first.
     *
     * @param list<SubmissionStatus> $statuses empty for every status
     * @return list<WizardSubmissionInterface>
     */
    public function getSubmissions(string $formUuid, array $statuses = [], int $limit = 100, int $offset = 0): array;

    /**
     * @param list<SubmissionStatus> $statuses empty for every status
     */
    public function countSubmissions(string $formUuid, array $statuses = []): int;
}
