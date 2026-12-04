<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Repository;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\TaxRateEntry;

/**
 * Entries are only added: there is deliberately no update or delete (ADR 021).
 *
 * @internal
 */
interface TaxRateEntryRepositoryInterface
{
    public function add(TaxRateEntry $entry): void;

    /**
     * @return list<TaxRateEntry>
     */
    public function findAll(): array;
}
