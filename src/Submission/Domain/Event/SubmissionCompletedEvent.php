<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Event;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * A submission reached `completed`, exactly once per submission: right after it is stored when nothing holds it, or
 * when its payment completes. Dispatched synchronously after the submission is saved and before the confirmation
 * mails are queued; a listener that throws breaks the request (or the payment webhook), so defer slow work.
 *
 * @api
 */
final readonly class SubmissionCompletedEvent
{
    public function __construct(
        public FormInterface $wizard,
        public SubmissionInterface $submission,
    ) {
    }
}
