<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Event;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * A submission was stored, before mails, webhooks or payment start. Dispatched synchronously in the request by
 * `SubmissionCreator`; the status is `completed`, or `awaiting_payment` when a completion gate holds it.
 * `$payload` is the submitted data as entered, before uploads were finalised.
 *
 * @api
 */
final readonly class SubmissionCreatedEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public FormInterface $form,
        public SubmissionInterface $submission,
        public array $payload,
    ) {
    }
}
