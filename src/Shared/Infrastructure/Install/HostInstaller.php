<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Infrastructure\Install;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\Hive\Shared\Application\Check\CheckResult;
use Yiggle\Hive\Shared\Infrastructure\Compat\FormWizardNames;

/**
 * The two host files a Flex recipe would set up: the route imports and the Stimulus controllers. Inspects them, and
 * on request adds what is missing without touching what the host has.
 *
 * @internal
 */
final readonly class HostInstaller
{
    public const string ROUTES_FILE = 'config/routes/yiggle_hive.yaml';

    public const string CONTROLLERS_FILE = 'assets/controllers.json';

    private const string ROUTES_LABEL = 'Routes';

    private const string CONTROLLERS_LABEL = 'Stimulus controllers';

    private const string PACKAGE = '@yiggle/hive-bundle';

    private const string OLD_PACKAGE = '@' . FormWizardNames::OLD_ASSET_NAMESPACE;

    private const string ROUTES = <<<'YAML'
        # Added by bin/console yiggle:hive:install.
        yiggle_hive_admin:
            resource: '@YiggleHiveBundle/config/routes/admin.yaml'

        yiggle_hive_website:
            resource: '@YiggleHiveBundle/config/routes/website.yaml'

        YAML;

    private const string INSTALL_HINT = 'run bin/console yiggle:hive:install';

    public function __construct(
        #[Autowire(param: 'kernel.project_dir')]
        private string $projectDir,
        private string $packageFile = __DIR__ . '/../../../../assets/package.json',
    ) {
    }

    /**
     * @phpstan-impure reads, and on install writes, the host's files
     */
    public function routes(bool $install): CheckResult
    {
        foreach ($this->routeFiles() as $file) {
            $content = (string) file_get_contents($this->projectDir . '/' . $file);
            if (str_contains($content, '@' . FormWizardNames::OLD_BUNDLE_NAME . '/')) {
                return CheckResult::error(self::ROUTES_LABEL, \sprintf('%s imports the routes through @%s, which no longer exists; write @YiggleHiveBundle instead.', $file, FormWizardNames::OLD_BUNDLE_NAME));
            }
            if (preg_match('/type:\s*[\'"]?' . FormWizardNames::OLD_CONFIG_ROOT . '\b/', $content) === 1) {
                return CheckResult::warning(self::ROUTES_LABEL, \sprintf('%s imports the routes with the type "%s", which stops working in 1.0; write "yiggle_hive".', $file, FormWizardNames::OLD_CONFIG_ROOT));
            }
            if (str_contains($content, '@YiggleHiveBundle/config/routes/') || preg_match('/type:\s*[\'"]?yiggle_hive\b/', $content) === 1) {
                return CheckResult::ok(self::ROUTES_LABEL, \sprintf('Imported in %s.', $file));
            }
        }

        if (! $install) {
            return CheckResult::error(self::ROUTES_LABEL, 'The website and admin routes are not imported; ' . self::INSTALL_HINT . '.');
        }

        $target = $this->projectDir . '/' . self::ROUTES_FILE;
        if (! is_dir(\dirname($target)) && ! mkdir(\dirname($target), 0o777, true) && ! is_dir(\dirname($target))) {
            return CheckResult::error(self::ROUTES_LABEL, \sprintf('Cannot create the directory of %s.', self::ROUTES_FILE));
        }
        file_put_contents($target, self::ROUTES);

        return CheckResult::ok(self::ROUTES_LABEL, \sprintf('Created %s.', self::ROUTES_FILE));
    }

    /**
     * @phpstan-impure reads, and on install writes, the host's files
     */
    public function controllers(bool $install): CheckResult
    {
        $available = $this->bundleControllers();
        $path = $this->projectDir . '/' . self::CONTROLLERS_FILE;
        if (! is_file($path) && ! $install) {
            return CheckResult::warning(self::CONTROLLERS_LABEL, \sprintf('%s does not exist, so the form runs without its controllers; install symfony/stimulus-bundle and %s.', self::CONTROLLERS_FILE, self::INSTALL_HINT));
        }

        $json = is_file($path) ? json_decode((string) file_get_contents($path), false) : (object) [
            'controllers' => new \stdClass(),
            'entrypoints' => [],
        ];
        if (! $json instanceof \stdClass) {
            return CheckResult::error(self::CONTROLLERS_LABEL, \sprintf('%s is not valid JSON.', self::CONTROLLERS_FILE));
        }
        $packages = $json->controllers ?? null;
        if (! $packages instanceof \stdClass) {
            $packages = new \stdClass();
        }

        $moved = false;
        if (! isset($packages->{self::PACKAGE}) && isset($packages->{self::OLD_PACKAGE})) {
            if (! $install) {
                return CheckResult::warning(self::CONTROLLERS_LABEL, \sprintf('%s registers the controllers under "%s", which stops working in 1.0; %s.', self::CONTROLLERS_FILE, self::OLD_PACKAGE, self::INSTALL_HINT));
            }
            $packages->{self::PACKAGE} = $packages->{self::OLD_PACKAGE};
            unset($packages->{self::OLD_PACKAGE});
            $moved = true;
        }

        $registered = $packages->{self::PACKAGE} ?? new \stdClass();
        if (! $registered instanceof \stdClass) {
            return CheckResult::error(self::CONTROLLERS_LABEL, \sprintf('"%s" in %s is not an object.', self::PACKAGE, self::CONTROLLERS_FILE));
        }
        $missing = array_values(array_filter(array_keys($available), static fn (string $name): bool => ! isset($registered->{$name})));

        if (! $install) {
            return $missing === []
                ? CheckResult::ok(self::CONTROLLERS_LABEL, \sprintf('All %d controllers are registered in %s.', \count($available), self::CONTROLLERS_FILE))
                : CheckResult::warning(self::CONTROLLERS_LABEL, \sprintf('Not registered in %s: %s; %s.', self::CONTROLLERS_FILE, implode(', ', $missing), self::INSTALL_HINT));
        }

        if ($missing === [] && ! $moved && is_file($path)) {
            return CheckResult::ok(self::CONTROLLERS_LABEL, \sprintf('All %d controllers were already registered in %s.', \count($available), self::CONTROLLERS_FILE));
        }

        foreach ($missing as $name) {
            $registered->{$name} = $available[$name];
        }
        $packages->{self::PACKAGE} = $registered;
        $json->controllers = $packages;
        if (! is_dir(\dirname($path))) {
            mkdir(\dirname($path), 0o777, true);
        }
        file_put_contents($path, json_encode($json, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR) . "\n");

        return CheckResult::ok(self::CONTROLLERS_LABEL, implode(' ', array_filter([
            $moved ? \sprintf('Moved the controllers from "%s" to "%s".', self::OLD_PACKAGE, self::PACKAGE) : null,
            $missing !== [] ? \sprintf('Registered %s in %s.', implode(', ', $missing), self::CONTROLLERS_FILE) : null,
        ])));
    }

    /**
     * The host's route files, relative to the project directory.
     *
     * @return list<string>
     */
    private function routeFiles(): array
    {
        $files = [];
        foreach (['config/routes.*', 'config/routes/*.*', 'config/routes/*/*.*'] as $pattern) {
            foreach (glob($this->projectDir . '/' . $pattern) ?: [] as $file) {
                if (is_file($file) && \in_array(pathinfo($file, \PATHINFO_EXTENSION), ['yaml', 'yml', 'php', 'xml'], true)) {
                    $files[] = substr($file, \strlen($this->projectDir) + 1);
                }
            }
        }

        return $files;
    }

    /**
     * The controllers the bundle ships, with the options Flex would copy from its package.json.
     *
     * @return array<string, \stdClass>
     */
    private function bundleControllers(): array
    {
        $package = json_decode((string) file_get_contents($this->packageFile), true, flags: \JSON_THROW_ON_ERROR);
        $controllers = \is_array($package) && \is_array($package['symfony']['controllers'] ?? null) ? $package['symfony']['controllers'] : [];

        $options = [];
        foreach ($controllers as $name => $controller) {
            if (! \is_string($name) || ! \is_array($controller)) {
                continue;
            }
            $options[$name] = (object) array_filter([
                'enabled' => $controller['enabled'] ?? true,
                'fetch' => $controller['fetch'] ?? 'eager',
                'autoimport' => $controller['autoimport'] ?? null,
            ], static fn (mixed $value): bool => $value !== null);
        }

        return $options;
    }
}
