<?php

declare(strict_types=1);

// One admin request for RefundReservationMySqlTest: at the shared start moment, reserves a refund of everything left
// of the order under the given idempotency key. Prints "created", "existing" or "refused".

use Doctrine\ORM\EntityManagerInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Refund\RefundCalculator;
use Yiggle\FormWizardBundle\Commerce\Application\Refund\RefundNotPossible;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Refund;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\RefundRepository;
use Yiggle\FormWizardBundle\Tests\Kernel\MySqlTestKernel;

require __DIR__ . '/../../../vendor/autoload.php';

[, $orderId, $paymentId, $key, $startAt] = $_SERVER['argv'];

$kernel = new MySqlTestKernel('test', false);
$kernel->boot();
$em = $kernel->getContainer()->get('doctrine.orm.entity_manager');
assert($em instanceof EntityManagerInterface);
$order = $em->find(Order::class, $orderId);
$payment = $em->find(SubmissionPayment::class, $paymentId);
assert($order instanceof Order && $payment instanceof SubmissionPayment);
$refunds = new RefundRepository($em);

time_sleep_until((float) $startAt);

$created = false;
try {
    $refunds->reserve($order, $key, static function (array $earlier) use ($order, $payment, $key, &$created): Refund {
        $plan = RefundCalculator::plan($order, $earlier, null);
        $created = true;

        return new Refund($order, $payment, count($earlier) + 1, $key, $plan->amount->cents, $plan->lines, new DateTimeImmutable());
    });
    echo $created ? 'created' : 'existing';
} catch (RefundNotPossible) {
    echo 'refused';
}

$kernel->shutdown();
