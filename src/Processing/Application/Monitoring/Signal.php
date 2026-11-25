<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\Application\Monitoring;

/**
 * @internal
 */
final readonly class Signal
{
    public function __construct(
        public string $key,
        public SignalStatus $status,
        public ?int $count = null,
        public ?\DateTimeImmutable $at = null,
    ) {
    }
}
