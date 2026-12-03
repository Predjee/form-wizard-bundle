<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Commerce\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Tests\Kernel\MySqlTestKernel;
use Yiggle\FormWizardBundle\Tests\Support\Migration\MigrationDatabase;

/**
 * Two visitors pay with the same single-use code at the same moment, in two processes on MySQL or MariaDB (FW-957):
 * both see the code as free, only one holds it. Runs only with FW_TEST_MYSQL_URL, see MySqlMigrationTest.
 */
final class DiscountCodeHoldMySqlTest extends KernelTestCase
{
    private const string VISITOR = __DIR__ . '/../../../../Support/Commerce/hold-discount-code.php';

    private Connection $connection;

    #[\Override]
    protected function setUp(): void
    {
        if (MigrationDatabase::url() === null) {
            self::markTestSkipped('Set FW_TEST_MYSQL_URL to run the MySQL tests.');
        }

        self::bootKernel();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->connection = $em->getConnection();
        MigrationDatabase::dropAllTables($this->connection);
        MigrationDatabase::baseline($this->connection);
        MigrationDatabase::upgrade($this->connection);

        $em->persist(new DiscountCode()->setCode('ONCE')->setValue(10)->setMaxUses(1));
        $em->flush();
    }

    public function testOnlyOneOfTwoSimultaneousVisitorsHoldsTheCode(): void
    {
        $startAt = (string) (microtime(true) + 3);
        $visitors = [$this->start('visitor-a', $startAt), $this->start('visitor-b', $startAt)];
        $results = array_map($this->finish(...), $visitors);
        sort($results);

        self::assertSame(['held', 'refused'], $results);
        self::assertContains($this->connection->fetchOne("SELECT held_by FROM fw_discount_codes WHERE code = 'ONCE'"), ['visitor-a', 'visitor-b']);
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return MySqlTestKernel::class;
    }

    /**
     * @return array{0: resource, 1: resource, 2: resource}
     */
    private function start(string $holder, string $startAt): array
    {
        $process = proc_open([\PHP_BINARY, self::VISITOR, 'ONCE', $holder, $startAt], [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);
        self::assertIsResource($process);

        return [$process, $pipes[1], $pipes[2]];
    }

    /**
     * @param array{0: resource, 1: resource, 2: resource} $visitor
     */
    private function finish(array $visitor): string
    {
        [$process, $output, $errors] = $visitor;
        $result = trim((string) stream_get_contents($output));
        $error = (string) stream_get_contents($errors);
        proc_close($process);
        self::assertContains($result, ['held', 'refused'], $error);

        return $result;
    }
}
