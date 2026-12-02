<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\Migrations\Exception\SkipMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Yiggle\FormWizardBundle\Migrations\Version20261202120000;

require_once __DIR__ . '/../../../migrations/Version20261202120000.php';

/**
 * Existing roles keep access after the permissions per task (FW-947).
 */
final class Version20261202120000Test extends TestCase
{
    private const int VIEW = 64;

    private const int ADD = 32;

    private const int EDIT = 16;

    private const int DELETE = 8;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        self::createPermissionsTable($this->connection);
    }

    public function testRolesKeepAccessThroughTheNewContexts(): void
    {
        self::seedRoles($this->connection);

        self::migrate($this->connection);

        self::assertSame(self::expectedGrants(), self::grants($this->connection));
    }

    public function testRunningTwiceChangesNothing(): void
    {
        self::seedRoles($this->connection);
        self::migrate($this->connection);
        $once = self::grants($this->connection);

        self::migrate($this->connection);

        self::assertSame($once, self::grants($this->connection));
    }

    public function testPermissionsAnAdministratorAlreadySetAreKept(): void
    {
        $this->connection->insert('se_permissions', [
            'context' => 'yiggle.dynamic_form_wizard',
            'permissions' => self::VIEW | self::EDIT,
            'idRoles' => 1,
        ]);
        $this->connection->insert('se_permissions', [
            'context' => 'yiggle.dynamic_form_wizard_integrations',
            'permissions' => 0,
            'idRoles' => 1,
        ]);

        self::migrate($this->connection);

        self::assertSame(0, (int) $this->connection->fetchOne("SELECT permissions FROM se_permissions WHERE idRoles = 1 AND context = 'yiggle.dynamic_form_wizard_integrations'"));
    }

    public function testSkippedWithoutSuluSecurity(): void
    {
        $this->connection->executeStatement('DROP TABLE se_permissions');

        $this->expectException(SkipMigration::class);
        self::migrate($this->connection);
    }

    public static function createPermissionsTable(Connection $connection): void
    {
        $id = $connection->getDatabasePlatform() instanceof SQLitePlatform
            ? 'id INTEGER PRIMARY KEY AUTOINCREMENT'
            : 'id INT AUTO_INCREMENT PRIMARY KEY';
        $connection->executeStatement(\sprintf('CREATE TABLE se_permissions (%s, context VARCHAR(191) NOT NULL, permissions SMALLINT NOT NULL, idRoles INT NOT NULL, UNIQUE (context, idRoles))', $id));
    }

    /**
     * Role 1 edits forms and views submissions, role 2 only views forms, role 3 has edit without view on forms (Sulu
     * allows ticking that) and role 4 sees nothing.
     */
    public static function seedRoles(Connection $connection): void
    {
        $rows = [
            [1, 'yiggle.dynamic_form_wizard', self::VIEW | self::ADD | self::EDIT | self::DELETE],
            [1, 'yiggle.dynamic_form_wizard_submissions', self::VIEW | self::DELETE],
            [2, 'yiggle.dynamic_form_wizard', self::VIEW],
            [3, 'yiggle.dynamic_form_wizard', self::EDIT],
            [4, 'yiggle.dynamic_form_wizard', 0],
            [4, 'yiggle.dynamic_form_wizard_submissions', 0],
        ];
        foreach ($rows as [$role, $context, $permissions]) {
            $connection->insert('se_permissions', [
                'context' => $context,
                'permissions' => $permissions,
                'idRoles' => $role,
            ]);
        }
    }

    /**
     * @return list<string>
     */
    public static function expectedGrants(): array
    {
        return [
            '1 yiggle.dynamic_form_wizard_integrations 80',
            '1 yiggle.dynamic_form_wizard_payment 80',
            '1 yiggle.dynamic_form_wizard_submissions_export 64',
            '2 yiggle.dynamic_form_wizard_integrations 64',
            '2 yiggle.dynamic_form_wizard_payment 64',
        ];
    }

    /**
     * Rows of the new contexts as "role context permissions".
     *
     * @return list<string>
     */
    public static function grants(Connection $connection): array
    {
        $rows = $connection->fetchAllNumeric(
            'SELECT idRoles, context, permissions FROM se_permissions'
            . " WHERE context IN ('yiggle.dynamic_form_wizard_integrations', 'yiggle.dynamic_form_wizard_payment', 'yiggle.dynamic_form_wizard_submissions_export')"
            . ' ORDER BY idRoles, context',
        );

        return array_map(static fn (array $row): string => implode(' ', array_map(strval(...), $row)), $rows);
    }

    public static function migrate(Connection $connection): void
    {
        $migration = new Version20261202120000($connection, new NullLogger());
        $migration->up($connection->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }
}
