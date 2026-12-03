<?php

declare(strict_types=1);

// One visitor for DiscountCodeHoldMySqlTest: waits for the shared start moment, checks the code like the wizard does,
// then tries to hold it. Prints "held" or "refused".

use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\DiscountCodeRepository;
use Yiggle\FormWizardBundle\Tests\Kernel\MySqlTestKernel;

require __DIR__ . '/../../../vendor/autoload.php';

[, $code, $holder, $startAt] = $_SERVER['argv'];

$kernel = new MySqlTestKernel('test', false);
$kernel->boot();
$registry = $kernel->getContainer()->get('doctrine');
assert($registry instanceof ManagerRegistry);
$codes = new DiscountCodeRepository($registry);

time_sleep_until((float) $startAt);

$now = new DateTimeImmutable();
$usable = $codes->findByCode($code)?->isUsableFor('form', $now, $holder) === true;
echo $usable && $codes->hold($code, $holder, $now->modify('+30 minutes'), $now) ? 'held' : 'refused';

$kernel->shutdown();
