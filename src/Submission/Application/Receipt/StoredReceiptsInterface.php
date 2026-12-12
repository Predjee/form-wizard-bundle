<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Receipt;

use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Keeps the receipt a submission was placed with, so what the customer paid never changes with the form.
 * Core stores nothing; Commerce stores an order.
 *
 * @internal
 */
interface StoredReceiptsInterface
{
    /**
     * Called before the new submission is flushed, so both are written together. An empty receipt stores nothing.
     */
    public function store(SubmissionInterface $submission, ReceiptInterface $receipt): void;

    /**
     * @return ReceiptInterface|null null when nothing was stored for the submission
     */
    public function find(SubmissionInterface $submission): ?ReceiptInterface;

    /**
     * The stored receipts of a batch in one lookup, for screens that show many submissions at once.
     *
     * @param list<SubmissionInterface> $submissions
     *
     * @return array<string, ReceiptInterface> keyed by submission uuid; submissions without one are left out
     */
    public function findAll(array $submissions): array;

    /**
     * How many submissions of the form keep a stored receipt; the builder tells editors a price change leaves them alone.
     */
    public function countForForm(string $formUuid): int;
}
