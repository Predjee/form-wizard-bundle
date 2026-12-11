<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Infrastructure\Symfony\Routing;

use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Collects the controller directories of optional contexts for HiveRouteLoader while their service files load.
 *
 * @internal
 */
final class ModuleRoutes
{
    public const string PARAMETER = 'yiggle_hive.routing.module_directories';

    private function __construct()
    {
    }

    /**
     * @param list<string> $website
     * @param list<string> $admin
     */
    public static function add(ContainerBuilder $builder, array $website = [], array $admin = []): void
    {
        $directories = $builder->hasParameter(self::PARAMETER) ? $builder->getParameter(self::PARAMETER) : [];
        $directories = \is_array($directories) ? $directories : [];
        foreach ([
            'website' => $website,
            'admin' => $admin,
        ] as $routeSet => $added) {
            if ($added !== []) {
                $directories[$routeSet] = [...(\is_array($directories[$routeSet] ?? null) ? $directories[$routeSet] : []), ...$added];
            }
        }

        $builder->setParameter(self::PARAMETER, $directories);
    }
}
