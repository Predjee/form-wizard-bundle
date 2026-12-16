<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Metadata;

/**
 * Labels are translation keys (domain `admin`).
 *
 * @api
 */
final class AdminListColumn
{
    public const string VISIBILITY_ALWAYS = 'always';

    public const string VISIBILITY_YES = 'yes';

    public const string VISIBILITY_NO = 'no';

    public const string VISIBILITY_NEVER = 'never';

    private string $type = 'string';

    private string $visibility = self::VISIBILITY_NO;

    private bool $searchable = false;

    private bool $sortable = true;

    private bool $shrink = false;

    private ?string $filterType = null;

    /**
     * @var array<string, string>|null
     */
    private ?array $filterOptions = null;

    private ?string $entityField = null;

    public function __construct(
        private readonly string $name,
        private readonly ?string $label = null,
    ) {
    }

    /**
     * Such as `datetime` or `bool`.
     */
    public function type(string $type): self
    {
        $this->type = $type;

        return $this;
    }

    /**
     * Cannot be hidden.
     */
    public function alwaysVisible(): self
    {
        return $this->visibility(self::VISIBILITY_ALWAYS);
    }

    public function visible(): self
    {
        return $this->visibility(self::VISIBILITY_YES);
    }

    /**
     * Only used by the list itself, such as a filter on an entity.
     */
    public function neverVisible(): self
    {
        return $this->visibility(self::VISIBILITY_NEVER);
    }

    public function searchable(): self
    {
        $this->searchable = true;

        return $this;
    }

    public function notSortable(): self
    {
        $this->sortable = false;

        return $this;
    }

    public function shrink(): self
    {
        $this->shrink = true;

        return $this;
    }

    /**
     * Such as `date` or `boolean`.
     */
    public function filter(string $type): self
    {
        $this->filterType = $type;

        return $this;
    }

    /**
     * @param array<string, string> $options value => label translation key
     */
    public function filterOptions(array $options): self
    {
        $this->filterType = 'select';
        $this->filterOptions = $options;

        return $this;
    }

    /**
     * Of the list's entity (AdminListBuilder::entity()), e.g. `settings.maxPlaces`.
     */
    public function entityField(string $field): self
    {
        $this->entityField = $field;

        return $this;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function label(): ?string
    {
        return $this->label;
    }

    public function columnType(): string
    {
        return $this->type;
    }

    public function visibilityMode(): string
    {
        return $this->visibility;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    public function isSortable(): bool
    {
        return $this->sortable;
    }

    public function isShrunk(): bool
    {
        return $this->shrink;
    }

    public function filterType(): ?string
    {
        return $this->filterType;
    }

    /**
     * @return array<string, string>|null
     */
    public function selectOptions(): ?array
    {
        return $this->filterOptions;
    }

    public function mappedField(): ?string
    {
        return $this->entityField;
    }

    private function visibility(string $visibility): self
    {
        $this->visibility = $visibility;

        return $this;
    }
}
