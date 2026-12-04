<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Domain\Repository;

use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Application-level abstraction over submission persistence.
 *
 * This prevents Application services from depending directly on Doctrine.
 *
 * @api
 * @use-only
 */
interface WizardSubmissionRepositoryInterface
{
    public function save(WizardSubmissionInterface $submission): void;

    /**
     * Registers the removal without flushing; the caller flushes (ADR 003). The uploaded files are deleted after
     * that flush.
     */
    public function remove(WizardSubmissionInterface $submission): void;

    public function findByUuid(string $uuid): ?WizardSubmissionInterface;

    /**
     * @return iterable<int, WizardSubmissionInterface>
     */
    public function iterateByFormUuid(string $formUuid): iterable;
}
