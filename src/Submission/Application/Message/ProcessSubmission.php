<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Message;

/**
 * @internal
 */
final class ProcessSubmission
{
    public function __construct(
        public string $submissionUuid
    ) {
    }
}
