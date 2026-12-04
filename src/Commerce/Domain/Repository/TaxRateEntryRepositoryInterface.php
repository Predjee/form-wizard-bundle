<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Repository;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\TaxRateEntry;

/**
 * Entries are never updated; only an entry that has not taken effect may be removed (ADR 021).
 *
 * @internal
 */
interface TaxRateEntryRepositoryInterface
{
    public function add(TaxRateEntry $entry): void;

    public function findById(int $id): ?TaxRateEntry;

    public function remove(TaxRateEntry $entry): void;

    /**
     * @return list<TaxRateEntry>
     */
    public function findAll(): array;
}
