<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Shared\Infrastructure\Install;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Shared\Application\Check\CheckStatus;
use Yiggle\Hive\Shared\Infrastructure\Install\HostInstaller;

final class HostInstallerTest extends TestCase
{
    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/hive_install_' . bin2hex(random_bytes(4));
        mkdir($this->project . '/config/routes', 0o777, true);
        mkdir($this->project . '/assets', 0o777, true);
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->project, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->project);
    }

    public function testAFreshHostGetsTheRoutesAndEveryControllerOnce(): void
    {
        $installer = new HostInstaller($this->project);
        self::assertSame(CheckStatus::Error, $installer->routes(install: false)->status);
        self::assertSame(CheckStatus::Warning, $installer->controllers(install: false)->status);

        self::assertSame('Created config/routes/yiggle_hive.yaml.', $installer->routes(install: true)->message);
        self::assertSame(CheckStatus::Ok, $installer->controllers(install: true)->status);
        $routes = (string) file_get_contents($this->project . '/config/routes/yiggle_hive.yaml');
        $controllers = (string) file_get_contents($this->project . '/assets/controllers.json');

        self::assertStringContainsString("resource: '@YiggleHiveBundle/config/routes/website.yaml'", $routes);
        self::assertSame([
            'enabled' => true,
            'fetch' => 'lazy',
        ], $this->controllersJson()['controllers']['@yiggle/hive-bundle']['condition']);
        self::assertStringContainsString('"entrypoints": []', $controllers);

        self::assertStringStartsWith('Imported in', $installer->routes(install: true)->message);
        self::assertStringContainsString('already registered', $installer->controllers(install: true)->message);
        self::assertSame($routes, file_get_contents($this->project . '/config/routes/yiggle_hive.yaml'));
        self::assertSame($controllers, file_get_contents($this->project . '/assets/controllers.json'));
        self::assertSame(CheckStatus::Ok, $installer->routes(install: false)->status);
        self::assertSame(CheckStatus::Ok, $installer->controllers(install: false)->status);
    }

    public function testTheHostsOwnImportsAndControllerSettingsStay(): void
    {
        file_put_contents($this->project . '/config/routes/forms.yaml', "forms:\n    resource: website\n    type: yiggle_hive\n");
        file_put_contents($this->project . '/assets/controllers.json', json_encode([
            'controllers' => [
                '@symfony/ux-turbo' => [
                    'turbo-core' => [
                        'enabled' => true,
                        'fetch' => 'eager',
                    ],
                ],
                '@yiggle/form-wizard-bundle' => [
                    'captcha' => [
                        'enabled' => false,
                        'fetch' => 'lazy',
                    ],
                ],
            ],
            'entrypoints' => [],
        ], \JSON_THROW_ON_ERROR));
        $installer = new HostInstaller($this->project);
        self::assertSame(CheckStatus::Warning, $installer->controllers(install: false)->status);

        self::assertSame('Imported in config/routes/forms.yaml.', $installer->routes(install: true)->message);
        $installer->controllers(install: true);

        self::assertFileDoesNotExist($this->project . '/config/routes/yiggle_hive.yaml');
        $controllers = $this->controllersJson()['controllers'];
        self::assertArrayNotHasKey('@yiggle/form-wizard-bundle', $controllers);
        self::assertSame([
            'enabled' => false,
            'fetch' => 'lazy',
        ], $controllers['@yiggle/hive-bundle']['captcha']);
        self::assertArrayHasKey('condition', $controllers['@yiggle/hive-bundle']);
        self::assertArrayHasKey('@symfony/ux-turbo', $controllers);
    }

    public function testImportsUnderTheOldNamesAreReported(): void
    {
        $installer = new HostInstaller($this->project);
        file_put_contents($this->project . '/config/routes/yiggle_form_wizard_admin.yaml', "yiggle_form_wizard_admin:\n    resource: '@YiggleFormWizardBundle/config/routes/admin.yaml'\n");

        self::assertSame(CheckStatus::Error, $installer->routes(install: true)->status);
        self::assertFileDoesNotExist($this->project . '/config/routes/yiggle_hive.yaml');

        file_put_contents($this->project . '/config/routes/yiggle_form_wizard_admin.yaml', "fw_admin_api:\n    resource: admin\n    type: yiggle_form_wizard\n");
        self::assertSame(CheckStatus::Warning, $installer->routes(install: false)->status);
    }

    /**
     * @return array{controllers: array<string, array<string, array<string, mixed>>>}
     */
    private function controllersJson(): array
    {
        /** @var array{controllers: array<string, array<string, array<string, mixed>>>} */
        return json_decode((string) file_get_contents($this->project . '/assets/controllers.json'), true, flags: \JSON_THROW_ON_ERROR);
    }
}
