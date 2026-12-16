<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Application\Admin;

/**
 * Admin translation keys; drawn by the `hive_table` adapter.
 *
 * @internal
 */
final readonly class EmptyListState
{
    public const string ADAPTER = 'hive_table';

    public function __construct(
        private string $title,
        private string $next,
        private ?string $add = null,
        private bool $allClear = false,
    ) {
    }

    /**
     * For a list of problems, where empty is good news: there is no add button.
     */
    public static function allClear(string $title, string $next): self
    {
        return new self($title, $next, allClear: true);
    }

    /**
     * @return array<string, array{empty: string, next: string, add?: string, allClear?: true}>
     */
    public function adapterOptions(): array
    {
        $options = [
            'empty' => $this->title,
            'next' => $this->next,
        ];
        if ($this->add !== null) {
            $options['add'] = $this->add;
        }
        if ($this->allClear) {
            $options['allClear'] = true;
        }

        return [
            self::ADAPTER => $options,
        ];
    }
}
