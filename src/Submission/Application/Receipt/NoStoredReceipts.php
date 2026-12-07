<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Receipt;

use Yiggle\Hive\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Core default: forms without commerce have no prices to keep.
 *
 * @internal
 */
final readonly class NoStoredReceipts implements StoredReceiptsInterface
{
    #[\Override]
    public function store(WizardSubmissionInterface $submission, WizardReceiptInterface $receipt): void
    {
    }

    #[\Override]
    public function find(WizardSubmissionInterface $submission): ?WizardReceiptInterface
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
