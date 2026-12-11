<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Application\Admin;

/**
 * What an empty Sulu list says instead of its bare placeholder, as admin translation keys: what is missing, the next
 * step and, only for who may add, the button that adds the first item; or, for a list where empty is good news, that
 * all is clear. Drawn by the `hive_table` adapter.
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
     * A list of problems: empty means nothing needs doing, so there is nothing to add either.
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
