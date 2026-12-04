<?php

declare(strict_types=1);

// One payment process for InvoiceNumberSequenceMySqlTest: at the shared start moment, takes invoice numbers in quick
// succession, each in its own transaction that stores it in the probe table; every fifth transaction fails and rolls
// back. Prints "done".

use Doctrine\DBAL\Connection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\InvoiceNumberSequence;
use Yiggle\FormWizardBundle\Tests\Kernel\MySqlTestKernel;

require __DIR__ . '/../../../vendor/autoload.php';

[, $process, $count, $startAt] = $_SERVER['argv'];

$kernel = new MySqlTestKernel('test', false);
$kernel->boot();
$connection = $kernel->getContainer()->get('doctrine.dbal.default_connection');
assert($connection instanceof Connection);
$sequence = new InvoiceNumberSequence($connection);

time_sleep_until((float) $startAt);

for ($i = 1; $i <= (int) $count; ++$i) {
    $sequence->prepare('default', 2027);
    $connection->beginTransaction();
    $number = $sequence->next('default', 2027);
    $connection->executeStatement('INSERT INTO fw_test_invoice_number_probe (number, process) VALUES (?, ?)', [$number, $process]);
    usleep(random_int(0, 2000));
    if ($i % 5 === 0) {
        $connection->rollBack();
    } else {
        $connection->commit();
    }
}

echo 'done';

$kernel->shutdown();
