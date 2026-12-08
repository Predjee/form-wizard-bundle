<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Exception\SkipMigration;
use PHPUnit\Framework\Assert;
use Psr\Log\NullLogger;
use Yiggle\FormWizardBundle\Migrations\Version20260401000000;

require_once __DIR__ . '/../../../migrations/Version20260401000000.php';

/**
 * A real MySQL or MariaDB database for the migration and upgrade tests: released databases are
 * loaded from a dump and brought to the current version by the bundle migrations, as `doctrine:migrations:migrate`
 * would on a host.
 *
 * Only used when FW_TEST_MYSQL_URL points to a database whose name ends in "_test"; every table in it is dropped.
 */
final class MigrationDatabase
{
    public const string ENV = 'FW_TEST_MYSQL_URL';

    public const string V042 = __DIR__ . '/../../Fixtures/Migration/v0.4.2-mysql.sql';

    public const string V050 = __DIR__ . '/../../Fixtures/Migration/v0.5.0-mysql.sql';

    private const string MIGRATIONS = __DIR__ . '/../../../migrations';

    public static function url(): ?string
    {
        $url = getenv(self::ENV);

        return \is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * An emptied database, or null when no test database is configured.
     */
    public static function connect(): ?Connection
    {
        $url = self::url();
        if ($url === null) {
            return null;
        }

        $connection = DriverManager::getConnection(new DsnParser([
            'mysql' => 'pdo_mysql',
        ])->parse($url));
        $database = $connection->getDatabase();
        if ($database === null || ! str_ends_with($database, '_test')) {
            Assert::fail(self::ENV . ' must name a database ending in "_test"; all its tables are dropped.');
        }
        self::dropAllTables($connection);

        return $connection;
    }

    public static function dropAllTables(Connection $connection): void
    {
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($connection->createSchemaManager()->introspectTableNames() as $table) {
                $connection->executeStatement('DROP TABLE ' . $table->toSQL($connection->getDatabasePlatform()));
            }
        } finally {
            $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    public static function load(Connection $connection, string $dump): void
    {
        $sql = (string) preg_replace('/^--.*$/m', '', (string) file_get_contents($dump));
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach (array_filter(array_map(trim(...), explode(";\n", $sql))) as $statement) {
                $connection->executeStatement($statement);
            }
        } finally {
            $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /**
     * Runs the baseline migration; false when it skipped a database that already has the bundle tables.
     */
    public static function baseline(Connection $connection): bool
    {
        return self::execute($connection, new Version20260401000000($connection, new NullLogger()));
    }

    /**
     * Runs every migration after the baseline; each skips what does not apply, such as permissions without Sulu.
     *
     * @param class-string<AbstractMigration>|null $until stops before this migration
     */
    public static function upgrade(Connection $connection, ?string $until = null): void
    {
        foreach (self::upgrades() as $migration) {
            if ($migration === $until) {
                return;
            }
            self::execute($connection, new $migration($connection, new NullLogger()));
        }
    }

    /**
     * Runs the unreleased migration again, as after a failed or repeated deploy. Doctrine never repeats a released
     * migration, and the earlier ones expect the `fw_*` names this one renames.
     */
    public static function rerunLatest(Connection $connection): void
    {
        $upgrades = self::upgrades();
        $latest = end($upgrades);
        if ($latest === false) {
            throw new \LogicException('No migration after the baseline.');
        }
        self::execute($connection, new $latest($connection, new NullLogger()));
    }

    /**
     * All rows of the tables, ordered, as a host would see them: the proof that an upgrade left data untouched.
     *
     * @param list<string> $tables
     * @return array<string, list<array<string, mixed>>>
     */
    public static function rows(Connection $connection, array $tables): array
    {
        $rows = [];
        foreach ($tables as $table) {
            $tableRows = $connection->fetchAllAssociative('SELECT * FROM ' . $table);
            usort($tableRows, static fn (array $a, array $b): int => serialize($a) <=> serialize($b));
            $rows[$table] = $tableRows;
        }

        return $rows;
    }

    /**
     * The bundle's tables: `hive_*`, or `fw_*` before the rename.
     *
     * @return list<string>
     */
    public static function bundleTables(Connection $connection, string $prefix = 'hive_'): array
    {
        $tables = [];
        foreach ($connection->createSchemaManager()->introspectTableNames() as $table) {
            $name = $table->getUnqualifiedName()->getValue();
            if (str_starts_with($name, $prefix)) {
                $tables[] = $name;
            }
        }
        sort($tables);

        return $tables;
    }

    /**
     * Every migration after the baseline, oldest first, read from the directory so a new one is never left out.
     *
     * @return list<class-string<AbstractMigration>>
     */
    private static function upgrades(): array
    {
        $files = glob(self::MIGRATIONS . '/Version*.php') ?: [];
        sort($files);
        $migrations = [];
        foreach ($files as $file) {
            $class = self::className($file);
            if ($class === Version20260401000000::class) {
                continue;
            }
            require_once $file;
            if (! is_subclass_of($class, AbstractMigration::class)) {
                throw new \LogicException(\sprintf('%s is not a migration.', $file));
            }
            $migrations[] = $class;
        }

        return $migrations;
    }

    /**
     * Released migrations keep their old namespace (ADR 012), new ones use the new one.
     */
    private static function className(string $file): string
    {
        $namespace = preg_match('/^namespace ([^;]+);/m', (string) file_get_contents($file), $match) === 1 ? $match[1] : '';

        return $namespace . '\\' . basename($file, '.php');
    }

    private static function execute(Connection $connection, AbstractMigration $migration): bool
    {
        try {
            $migration->up($connection->createSchemaManager()->introspectSchema());
        } catch (SkipMigration) {
            return false;
        }
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }

        return true;
    }
}
