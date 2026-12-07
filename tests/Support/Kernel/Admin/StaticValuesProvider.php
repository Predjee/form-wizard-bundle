<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Kernel\Admin;

/**
 * Stands in for a choices provider whose real one needs Sulu services the test kernel does not boot.
 */
final readonly class StaticValuesProvider
{
    /**
     * @return list<array{name: string, title: string}>
     */
    public function getValues(): array
    {
        return [[
            'name' => 'default',
            'title' => 'Default',
        ]];
    }
}
