<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Migration;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Exception\SkipMigration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpKernel\KernelInterface;
use Yiggle\FormWizardBundle\Migrations\Version20260401000000;
use Yiggle\FormWizardBundle\Migrations\Version20261125120000;
use Yiggle\FormWizardBundle\Tests\Kernel\IsolatedKernel;
use Yiggle\FormWizardBundle\Tests\Kernel\MinimalTestKernel;

require_once __DIR__ . '/../../../migrations/Version20260401000000.php';
require_once __DIR__ . '/../../../migrations/Version20261125120000.php';

/**
 * Bundle migrations on a real MySQL server (FW-802): a v0.4.2 database and an empty one both end
 * on exactly the schema of the ORM mapping, the check `doctrine:schema:validate` does.
 *
 * Runs only when FW_TEST_MYSQL_URL points to a database whose name ends in "_test"; every table
 * in it is dropped.
 */
final class MySqlMigrationTest extends TestCase
{
    private const string V042_FIXTURE = __DIR__ . '/../../Fixtures/Migration/v0.4.2-mysql.sql';

    private Connection $connection;

    protected function setUp(): void
    {
        $url = getenv('FW_TEST_MYSQL_URL');
        if (! \is_string($url) || $url === '') {
            self::markTestSkipped('Set FW_TEST_MYSQL_URL to run the MySQL migration tests.');
        }

        $this->connection = DriverManager::getConnection(new DsnParser([
            'mysql' => 'pdo_mysql',
        ])->parse($url));
        $database = $this->connection->getDatabase();
        if ($database === null || ! str_ends_with($database, '_test')) {
            self::fail('FW_TEST_MYSQL_URL must name a database ending in "_test"; all its tables are dropped.');
        }

        $this->dropAllTables();
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->close();
        }
    }

    public function testFreshInstallMatchesTheOrmMapping(): void
    {
        $this->execute(new Version20260401000000($this->connection, new NullLogger()));
        $this->upgrade();

        self::assertSame([], $this->schemaDiff());
    }

    public function testV042DatabaseIsUpgradedToTheOrmMapping(): void
    {
        $this->loadV042Fixture();

        try {
            $this->execute(new Version20260401000000($this->connection, new NullLogger()));
            self::fail('The baseline must skip a database that already has the bundle tables.');
        } catch (SkipMigration) {
        }
        $this->upgrade();

        self::assertSame([], $this->schemaDiff());
        self::assertSame([
            'cancelled' => 'cancelled',
            'completed' => 'completed',
            'expired' => 'awaiting_payment',
            'failed' => 'awaiting_payment',
            'free' => 'completed',
            'open' => 'awaiting_payment',
            'pending-free' => 'submitted',
            'refunded' => 'completed',
        ], $this->keyValue('SELECT uuid, status FROM fw_submission ORDER BY uuid'));
        self::assertSame([
            'cancelled' => 'cancelled',
            'completed' => 'completed',
            'expired' => 'expired',
            'failed' => 'failed',
            'open' => 'open',
            'refunded' => 'refunded',
        ], $this->keyValue('SELECT submission_uuid, status FROM fw_submission_payment ORDER BY submission_uuid'));
        self::assertEquals([
            'form_uuid' => 'form',
            'payment_mode' => 'fixed',
            'payment_provider' => 'mollie',
            'currency' => 'EUR',
            'fixed_amount' => '12.50',
            'discount_codes_enabled' => 0,
            'show_receipt' => 1,
        ], $this->connection->fetchAssociative('SELECT form_uuid, payment_mode, payment_provider, currency, fixed_amount, discount_codes_enabled, show_receipt FROM fw_form_payment_settings'));
        self::assertSame(1, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM fw_step_fields WHERE step_uuid = 'step' AND field_uuid = 'field'"));
    }

    public function testRolesKeepAccessAfterThePermissionsPerTask(): void
    {
        Version20261202120000Test::createPermissionsTable($this->connection);
        Version20261202120000Test::seedRoles($this->connection);

        Version20261202120000Test::migrate($this->connection);
        Version20261202120000Test::migrate($this->connection);

        self::assertSame(Version20261202120000Test::expectedGrants(), Version20261202120000Test::grants($this->connection));
    }

    private function upgrade(): void
    {
        $this->execute(new Version20261125120000($this->connection, new NullLogger()));
    }

    private function execute(AbstractMigration $migration): void
    {
        $migration->up($this->connection->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }

    private function loadV042Fixture(): void
    {
        $sql = (string) preg_replace('/^--.*$/m', '', (string) file_get_contents(self::V042_FIXTURE));
        foreach (array_filter(array_map(trim(...), explode(";\n", $sql))) as $statement) {
            $this->connection->executeStatement($statement);
        }
    }

    private function dropAllTables(): void
    {
        $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($this->connection->createSchemaManager()->introspectTableNames() as $table) {
                $this->connection->executeStatement('DROP TABLE ' . $table->toSQL($this->connection->getDatabasePlatform()));
            }
        } finally {
            $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /**
     * SQL that would bring the fw_ tables in line with the ORM mapping; empty when they match.
     *
     * @return list<string>
     */
    private function schemaDiff(): array
    {
        $target = IsolatedKernel::run(new MinimalTestKernel('test', false), function (KernelInterface $kernel): Schema {
            $em = $kernel->getContainer()->get('doctrine.orm.entity_manager');
            self::assertInstanceOf(EntityManagerInterface::class, $em);
            $events = $em->getEventManager();
            self::assertInstanceOf(EventManager::class, $events);
            $mysql = new EntityManager($this->connection, $em->getConfiguration(), $events);

            return new SchemaTool($mysql)->getSchemaFromMetadata($mysql->getMetadataFactory()->getAllMetadata());
        });

        foreach ($target->getTables() as $table) {
            $name = $table->getObjectName()->toString();
            if (! str_starts_with($name, 'fw_')) {
                $target->dropTable($name);
            }
        }

        $schemaManager = $this->connection->createSchemaManager();
        $diff = $schemaManager->createComparator()->compareSchemas($schemaManager->introspectSchema(), $target);

        return $this->connection->getDatabasePlatform()->getAlterSchemaSQL($diff);
    }

    /**
     * @return array<string, string>
     */
    private function keyValue(string $sql): array
    {
        /** @var array<string, string> */
        return $this->connection->fetchAllKeyValue($sql);
    }
}
