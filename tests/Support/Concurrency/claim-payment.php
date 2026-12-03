<?php

declare(strict_types=1);

// One request for PaymentClaimMySqlTest, like a webhook and the customer's return arriving together: at the shared
// start moment, claims the open payment as completed. Prints "claimed" or "refused".

use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\SubmissionPaymentRepository;
use Yiggle\FormWizardBundle\Tests\Kernel\MySqlTestKernel;

require __DIR__ . '/../../../vendor/autoload.php';

[, $paymentId, $startAt] = $_SERVER['argv'];

$kernel = new MySqlTestKernel('test', false);
$kernel->boot();
$registry = $kernel->getContainer()->get('doctrine');
assert($registry instanceof ManagerRegistry);
$payments = new SubmissionPaymentRepository($registry);
$payment = $payments->find($paymentId);
assert($payment instanceof SubmissionPayment);

time_sleep_until((float) $startAt);

echo $payments->claimTransition($payment, PaymentStatus::Open, PaymentStatus::Completed) ? 'claimed' : 'refused';

$kernel->shutdown();
