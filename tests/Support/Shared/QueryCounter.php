<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Shared;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

/**
 * Counts the statements sent to the database. Static because DoctrineBundle builds one middleware per connection.
 */
final class QueryCounter implements Middleware
{
    private static int $count = 0;

    public static function reset(): void
    {
        self::$count = 0;
    }

    public static function record(): void
    {
        ++self::$count;
    }

    public static function count(): int
    {
        return self::$count;
    }

    #[\Override]
    public function wrap(Driver $driver): Driver
    {
        return new class($driver) extends AbstractDriverMiddleware {
            #[\Override]
            public function connect(#[\SensitiveParameter] array $params): Connection
            {
                return new class(parent::connect($params)) extends AbstractConnectionMiddleware {
                    #[\Override]
                    public function prepare(string $sql): Statement
                    {
                        return new class(parent::prepare($sql)) extends AbstractStatementMiddleware {
                            #[\Override]
                            public function execute(): Result
                            {
                                QueryCounter::record();

                                return parent::execute();
                            }
                        };
                    }

                    #[\Override]
                    public function query(string $sql): Result
                    {
                        QueryCounter::record();

                        return parent::query($sql);
                    }

                    #[\Override]
                    public function exec(string $sql): int|string
                    {
                        QueryCounter::record();

                        return parent::exec($sql);
                    }
                };
            }
        };
    }
}
