<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Port;

use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Claimed before sending and marked sent after; a claim never marked sent (the worker died) can be claimed again after
 * {@see self::STALE_CLAIM_MINUTES}.
 *
 * @internal
 */
interface SentMailLogInterface
{
    public const int STALE_CLAIM_MINUTES = 15;

    /**
     * False when it was sent or another worker holds a recent claim.
     */
    public function claim(SubmissionInterface $submission, string $type): bool;

    public function markSent(SubmissionInterface $submission, string $type): void;

    /**
     * After a failure or with nothing to send, so a retry can send it.
     */
    public function release(SubmissionInterface $submission, string $type): void;
}
