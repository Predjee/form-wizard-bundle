<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Application\Admin;

/**
 * What an empty Sulu list says instead of its bare placeholder, as admin translation keys: what is missing, the next
 * step and, only for who may add, the button that adds the first item. Drawn by the `hive_table` adapter.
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
    ) {
    }

    /**
     * @return array<string, array{empty: string, next: string, add?: string}>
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

        return [
            self::ADAPTER => $options,
        ];
    }
}
