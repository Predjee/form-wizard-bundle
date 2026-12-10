<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Infrastructure\Symfony\Routing;

use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Collects the controller directories of optional contexts for FormWizardRouteLoader while their service files load.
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
        /** @var array<string, list<string>> $directories */
        $directories = $builder->hasParameter(self::PARAMETER) ? $builder->getParameter(self::PARAMETER) : [];
        foreach ([
            'website' => $website,
            'admin' => $admin,
        ] as $routeSet => $added) {
            if ($added !== []) {
                $directories[$routeSet] = [...$directories[$routeSet] ?? [], ...$added];
            }
        }

        $builder->setParameter(self::PARAMETER, $directories);
    }
}
