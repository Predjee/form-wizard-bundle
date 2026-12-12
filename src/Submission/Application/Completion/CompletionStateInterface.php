<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Completion;

/**
 * What a visitor's completed or held form needs to remember between requests.
 *
 * @internal
 */
interface CompletionStateInterface
{
    public function markCompleted(string $formId, ?CompletionSummary $summary = null): void;

    public function storeSummary(string $formId, CompletionSummary $summary): void;

    public function markHeldResult(string $formId, string $submissionUuid, CompletionStatus $status): void;

    public function getSubmissionUuid(string $formId): ?string;

    public function getRetryToken(string $formId): string;

    public function consumeHeldStatus(string $formId): ?CompletionStatus;

    public function getSummary(string $formId): ?CompletionSummary;

    /**
     * Whether the form was just completed; forgets that it was.
     */
    public function consume(string $formId): bool;

    public function clear(string $formId): void;
}
