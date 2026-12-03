<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

/**
 * Records admin changes to submissions; the entries are written after the admin request is flushed (ADR 004).
 *
 * @internal
 */
interface SubmissionActivityLogInterface
{
    public function record(SubmissionActivity $activity): void;
}
