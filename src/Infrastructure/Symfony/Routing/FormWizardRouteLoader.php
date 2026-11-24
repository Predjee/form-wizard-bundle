<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Symfony\Routing;

use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\RouteCollection;

/**
 * @internal Loads the bundle's website or admin routes, adding the commerce controllers only when commerce is enabled.
 *
 * Hosts keep importing config/routes/website.yaml and config/routes/admin.yaml, which point here.
 */
final class FormWizardRouteLoader extends Loader
{
    public const string TYPE = 'yiggle_form_wizard';

    private const array DIRECTORIES = [
        'website' => [
            'core' => '@YiggleFormWizardBundle/src/Presentation/Web/Controller/',
            'commerce' => '@YiggleFormWizardBundle/src/Commerce/UserInterface/Controller/Website/',
        ],
        'admin' => [
            'core' => '@YiggleFormWizardBundle/src/Infrastructure/Sulu/Admin/Controller/',
            'commerce' => '@YiggleFormWizardBundle/src/Commerce/UserInterface/Controller/Admin/',
        ],
    ];

    public function __construct(
        #[Autowire(param: 'yiggle_form_wizard.commerce.enabled')]
        private readonly bool $commerceEnabled,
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
        $routes->addCollection($this->importDirectory(self::DIRECTORIES[$resource]['core']));
        if ($this->commerceEnabled) {
            $routes->addCollection($this->importDirectory(self::DIRECTORIES[$resource]['commerce']));
        }

        return $routes;
    }

    #[\Override]
    public function supports(mixed $resource, ?string $type = null): bool
    {
        return $type === self::TYPE;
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
