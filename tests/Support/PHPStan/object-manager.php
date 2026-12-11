<?php

declare(strict_types=1);

use Doctrine\Persistence\ManagerRegistry;
use Yiggle\Hive\Tests\Kernel\MinimalTestKernel;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

$kernel = new MinimalTestKernel('test', false);
$kernel->boot();

$doctrine = $kernel->getContainer()->get('doctrine');
$doctrine instanceof ManagerRegistry || throw new LogicException('The test kernel registers Doctrine.');

return $doctrine->getManager();
