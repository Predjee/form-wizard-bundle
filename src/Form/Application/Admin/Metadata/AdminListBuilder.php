<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Metadata;

/**
 * Collects the columns of one admin list, in the order they are added (ADR 016). Only the bundle turns it into
 * Sulu metadata.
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
     * The Doctrine entity a list reads with Sulu's list builder; columns then name the entity field they show.
     *
     * @param class-string $entityClass
     */
    public function entity(string $entityClass): self
    {
        $this->entityClass = $entityClass;

        return $this;
    }

    /**
     * A column, hidden until the editor shows it, sortable and not searchable, as in Sulu. The label is a
     * translation key (domain `admin`).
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
