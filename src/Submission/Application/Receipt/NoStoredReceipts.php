<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Receipt;

use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Core default: forms without commerce have no prices to keep.
 *
 * @internal
 */
final readonly class NoStoredReceipts implements StoredReceiptsInterface
{
    #[\Override]
    public function store(SubmissionInterface $submission, ReceiptInterface $receipt): void
    {
    }

    #[\Override]
    public function find(SubmissionInterface $submission): ?ReceiptInterface
    {
        return null;
    }

    #[\Override]
    public function findAll(array $submissions): array
    {
        return [];
    }

    #[\Override]
    public function countForForm(string $formUuid): int
    {
        return 0;
    }
}
