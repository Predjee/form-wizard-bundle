<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Event;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * An editor cancelled a registration. Dispatched synchronously in the admin request, after the status changed and
 * before the flush. Money is never refunded by a cancellation.
 *
 * @api
 */
final readonly class SubmissionCancelledEvent
{
    public function __construct(
        public FormInterface $form,
        public SubmissionInterface $submission,
        public bool $placesReleased,
    ) {
    }
}
