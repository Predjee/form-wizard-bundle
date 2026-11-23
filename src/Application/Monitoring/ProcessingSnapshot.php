<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Monitoring;

/**
 * Raw figures of the background processing at one moment; null means the figure could not be read.
 */
final readonly class ProcessingSnapshot
{
    public function __construct(
        public \DateTimeImmutable $now,
        public ?int $queued,
        public ?int $failed,
        public ?\DateTimeImmutable $workerSeenAt,
        public int $unconfirmed,
        public int $openPayments,
    ) {
    }
}
