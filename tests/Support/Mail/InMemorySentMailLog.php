<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Mail;

use Yiggle\FormWizardBundle\Mail\Application\Port\SentMailLogInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * The sent-mail log in memory, with claims that can be made stale to simulate a crashed worker.
 */
final class InMemorySentMailLog implements SentMailLogInterface
{
    /**
     * @var array<string, bool> sent per type
     */
    private array $entries = [];

    /**
     * @var array<string, true>
     */
    private array $stale = [];

    #[\Override]
    public function claim(WizardSubmissionInterface $submission, string $type): bool
    {
        if (isset($this->entries[$type]) && ($this->entries[$type] || ! isset($this->stale[$type]))) {
            return false;
        }

        $this->entries[$type] = false;
        unset($this->stale[$type]);

        return true;
    }

    #[\Override]
    public function markSent(WizardSubmissionInterface $submission, string $type): void
    {
        $this->entries[$type] = true;
    }

    #[\Override]
    public function release(WizardSubmissionInterface $submission, string $type): void
    {
        if (($this->entries[$type] ?? true) === false) {
            unset($this->entries[$type]);
        }
    }

    /**
     * Lets every unsent claim pass the stale threshold.
     */
    public function expireClaims(): void
    {
        foreach ($this->entries as $type => $sent) {
            if (! $sent) {
                $this->stale[$type] = true;
            }
        }
    }

    public function isSent(string $type): bool
    {
        return $this->entries[$type] ?? false;
    }

    public function isClaimed(string $type): bool
    {
        return isset($this->entries[$type]);
    }
}
