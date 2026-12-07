<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Set\ValueObject\SetList;
use Rector\Set\ValueObject\LevelSetList;

return static function (RectorConfig $rectorConfig): void {
    $rectorConfig->paths([
        __DIR__ . '/src',
        __DIR__ . '/migrations',
        __DIR__ . '/tests',
    ]);

    $rectorConfig->sets([
        LevelSetList::UP_TO_PHP_84,
        // DIT ZIJN DE BELANGRIJKSTE VOOR PHPSTAN LEVEL 7:
        SetList::TYPE_DECLARATION,
        SetList::DEAD_CODE,
    ]);

    $rectorConfig->skip([
        // Keep defensive casts on values coming from JSON config / database.
        \Rector\DeadCode\Rector\Cast\RecastingRemovalRector::class,
        // Shared may not depend on other contexts (deptrac); PublicApiTest checks these names exist.
        \Rector\Php55\Rector\String_\StringClassNameToClassConstantRector::class => [
            __DIR__ . '/src/Shared/Infrastructure/Compat/FormWizardNames.php',
        ],
        __DIR__ . '/vendor',
        __DIR__ . '/var',
    ]);
};
