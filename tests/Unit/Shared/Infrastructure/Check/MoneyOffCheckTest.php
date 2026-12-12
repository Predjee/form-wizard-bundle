<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Shared\Infrastructure\Check;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Shared\Application\Check\CheckStatus;
use Yiggle\Hive\Shared\Infrastructure\Check\MoneyOffCheck;

final class MoneyOffCheckTest extends TestCase
{
    public function testASiteWhoseFormsTookPaymentsIsToldToSwitchThemOn(): void
    {
        $connection = $this->connection();
        $connection->executeStatement("INSERT INTO hive_form_payment_settings (payment_mode) VALUES ('online')");

        $result = new MoneyOffCheck($connection, false)->check()[0];

        self::assertSame(CheckStatus::Error, $result->status);
        self::assertStringContainsString('commerce.enabled: true', $result->message);
    }

    public function testASiteWithoutPaymentsIsFine(): void
    {
        $connection = $this->connection();
        $connection->executeStatement("INSERT INTO hive_form_payment_settings (payment_mode) VALUES ('offline')");

        self::assertSame(CheckStatus::Ok, new MoneyOffCheck($connection, false)->check()[0]->status);
    }

    public function testAFreshSiteWithoutMoneyTablesIsSkipped(): void
    {
        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);

        self::assertSame(CheckStatus::Skipped, new MoneyOffCheck($connection, false)->check()[0]->status);
    }

    private function connection(): Connection
    {
        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $connection->executeStatement('CREATE TABLE hive_form_payment_settings (payment_mode VARCHAR(50))');
        $connection->executeStatement('CREATE TABLE hive_orders (id VARCHAR(36))');

        return $connection;
    }
}
