<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

/**
 * The stored answers of a form's submissions, without loading the submissions themselves.
 *
 * @internal
 */
interface SubmissionAnswerSourceInterface
{
    /**
     * One entry per submission: its answers keyed by step uuid, then by field name.
     *
     * @return iterable<int, array<string, mixed>>
     */
    public function iterateAnswersByFormUuid(string $formUuid): iterable;
}
