<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Completion;

use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;

/**
 * What a visitor's completed or held wizard needs to remember between requests.
 *
 * @internal
 */
interface CompletionStateInterface
{
    public function markCompleted(string $wizardId, ?ReceiptInterface $receipt = null): void;

    public function storeSummary(string $wizardId, ReceiptInterface $receipt): void;

    public function markHeldResult(string $wizardId, string $submissionUuid, CompletionStatus $status): void;

    public function getSubmissionUuid(string $wizardId): ?string;

    public function getRetryToken(string $wizardId): string;

    public function consumeHeldStatus(string $wizardId): ?CompletionStatus;

    public function getSummary(string $wizardId): ?ReceiptInterface;

    /**
     * Whether the wizard was just completed; forgets that it was.
     */
    public function consume(string $wizardId): bool;

    public function clear(string $wizardId): void;
}
