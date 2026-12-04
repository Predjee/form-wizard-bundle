<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Commerce;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\TaxRateEntry;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\TaxRateEntryRepositoryInterface;

final class InMemoryTaxRateEntries implements TaxRateEntryRepositoryInterface
{
    /**
     * @var array<int, TaxRateEntry>
     */
    private array $entries = [];

    private int $nextId = 1;

    /**
     * @param list<TaxRateEntry> $entries
     */
    public function __construct(array $entries = [])
    {
        foreach ($entries as $entry) {
            $this->add($entry);
        }
    }

    #[\Override]
    public function add(TaxRateEntry $entry): void
    {
        $id = $this->nextId++;
        new \ReflectionProperty(TaxRateEntry::class, 'id')->setValue($entry, $id);
        $this->entries[$id] = $entry;
    }

    #[\Override]
    public function findById(int $id): ?TaxRateEntry
    {
        return $this->entries[$id] ?? null;
    }

    #[\Override]
    public function remove(TaxRateEntry $entry): void
    {
        unset($this->entries[(int) $entry->getId()]);
    }

    #[\Override]
    public function findAll(): array
    {
        $entries = array_values($this->entries);
        usort($entries, static fn (TaxRateEntry $a, TaxRateEntry $b): int => [$a->getValidFrom(), $a->getId()] <=> [$b->getValidFrom(), $b->getId()]);

        return $entries;
    }
}
