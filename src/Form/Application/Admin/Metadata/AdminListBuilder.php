<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Metadata;

/**
 * Only the bundle turns it into Sulu metadata.
 *
 * @api
 */
final class AdminListBuilder
{
    /**
     * @var array<string, AdminListColumn>
     */
    private array $columns = [];

    /**
     * @var class-string|null
     */
    private ?string $entityClass = null;

    /**
     * The Doctrine entity the list reads through Sulu's list builder; columns then name an entity field to show.
     *
     * @param class-string $entityClass
     */
    public function entity(string $entityClass): self
    {
        $this->entityClass = $entityClass;

        return $this;
    }

    /**
     * Hidden until the editor shows it, sortable and not searchable, as in Sulu. The label is a translation key (domain
     * `admin`).
     */
    public function column(string $name, ?string $label = null): AdminListColumn
    {
        if (isset($this->columns[$name])) {
            throw new \LogicException(\sprintf('The column "%s" is added twice.', $name));
        }

        return $this->columns[$name] = new AdminListColumn($name, $label);
    }

    /**
     * @return class-string|null
     */
    public function entityClass(): ?string
    {
        return $this->entityClass;
    }

    /**
     * @return list<AdminListColumn>
     */
    public function columns(): array
    {
        return array_values($this->columns);
    }
}
