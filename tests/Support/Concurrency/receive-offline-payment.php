<?php

declare(strict_types=1);

// One admin request for OrderLockMySqlTest: at the shared start moment, records the money of the order as received
// under the order's lock. Prints "received" or "already".

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Infrastructure\Doctrine\OrderRepository;
use Yiggle\Hive\Tests\Kernel\MySqlTestKernel;

require __DIR__ . '/../../../vendor/autoload.php';

[, $orderId, $startAt] = $_SERVER['argv'];

$kernel = new MySqlTestKernel('test', false);
$kernel->boot();
$doctrine = $kernel->getContainer()->get('doctrine');
assert($doctrine instanceof ManagerRegistry);
$em = $doctrine->getManager();
assert($em instanceof EntityManagerInterface);
$order = $em->find(Order::class, $orderId);
assert($order instanceof Order);
$orders = new OrderRepository($doctrine);

time_sleep_until((float) $startAt);

$now = new DateTimeImmutable();
echo $orders->exclusively($order, static fn (Order $locked): bool => $locked->receivePayment($now, $now)) ? 'received' : 'already';

$kernel->shutdown();
