<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Infrastructure\Symfony\Routing;

use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\RouteCollection;
use Yiggle\Hive\Shared\Infrastructure\Compat\FormWizardNames;

/**
 * @internal Loads the bundle's website or admin routes, plus the controller directories that enabled modules add
 * through `yiggle_hive.routing.module_directories`.
 *
 * Hosts keep importing config/routes/website.yaml and config/routes/admin.yaml, which point here.
 */
final class FormWizardRouteLoader extends Loader
{
    public const string TYPE = 'yiggle_hive';

    private const array DIRECTORIES = [
        'website' => ['@YiggleHiveBundle/src/Submission/UserInterface/Controller/Website/'],
        'admin' => [
            '@YiggleHiveBundle/src/Form/UserInterface/Controller/Admin/',
            '@YiggleHiveBundle/src/Submission/UserInterface/Controller/Admin/',
            '@YiggleHiveBundle/src/Notification/UserInterface/Mail/Controller/Admin/',
            '@YiggleHiveBundle/src/Notification/UserInterface/Webhook/Controller/Admin/',
            '@YiggleHiveBundle/src/Processing/UserInterface/Controller/Admin/',
        ],
    ];

    /**
     * @param array<string, list<string>> $moduleDirectories route set => controller directories
     */
    public function __construct(
        #[Autowire(param: ModuleRoutes::PARAMETER)]
        private readonly array $moduleDirectories,
        #[Autowire(param: 'kernel.environment')]
        ?string $env = null,
    ) {
        parent::__construct($env);
    }

    #[\Override]
    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        if (! \is_string($resource) || ! isset(self::DIRECTORIES[$resource])) {
            throw new \InvalidArgumentException(\sprintf('Unknown form wizard route set "%s", use "website" or "admin".', \is_string($resource) ? $resource : get_debug_type($resource)));
        }

        $routes = new RouteCollection();
        foreach ([...self::DIRECTORIES[$resource], ...$this->moduleDirectories[$resource] ?? []] as $directory) {
            $routes->addCollection($this->importDirectory($directory));
        }

        return $routes;
    }

    #[\Override]
    public function supports(mixed $resource, ?string $type = null): bool
    {
        // The type from before the rename, for a host that wrote its own import; removed in 2.0.
        return $type === self::TYPE || $type === FormWizardNames::OLD_CONFIG_ROOT;
    }

    private function importDirectory(string $directory): RouteCollection
    {
        $routes = $this->import($directory, 'attribute');
        if (! $routes instanceof RouteCollection) {
            throw new \LogicException(\sprintf('Importing "%s" did not return a route collection.', $directory));
        }

        return $routes;
    }
}
