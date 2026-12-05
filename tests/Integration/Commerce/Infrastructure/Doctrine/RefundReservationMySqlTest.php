<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Commerce\Infrastructure\Doctrine;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InvoiceFixtures;
use Yiggle\FormWizardBundle\Tests\Support\Concurrency\MySqlConcurrencyTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Concurrency\ParallelProcesses;

/**
 * Two refunds of the same order at the same moment (FW-990a): the order row lock in RefundRepository::reserve lets
 * only one of them take the money, whether they come from one dialog or from two.
 */
final class RefundReservationMySqlTest extends MySqlConcurrencyTestCase
{
    private const string REQUEST = __DIR__ . '/../../../../Support/Concurrency/reserve-refund.php';

    private const string PAYMENT = '0192e7a0-0000-7000-8000-00000000f990';

    private string $order;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $form = new WizardForm('form')->setTitle('Paid form');
        $submission = new WizardSubmission('submission')->setForm($form)->setData([])->setStatus(SubmissionStatus::Completed);
        $payment = new SubmissionPayment($submission, 2800, 'EUR', 'test', self::PAYMENT);
        $payment->transitionTo(PaymentStatus::Completed);
        $order = InvoiceFixtures::order($submission);
        $order->followPayment(PaymentStatus::Completed, true, new \DateTimeImmutable());
        $this->em->persist($form);
        $this->em->persist($submission);
        $this->em->persist($payment);
        $this->em->persist($order);
        $this->em->flush();
        $this->order = $order->getId();
    }

    public function testTwoDialogsRefundingEverythingRefundOnce(): void
    {
        $results = ParallelProcesses::run(self::REQUEST, [[$this->order, self::PAYMENT, 'dialog-a'], [$this->order, self::PAYMENT, 'dialog-b']], ['created', 'refused']);

        self::assertSame(['created', 'refused'], $results);
        self::assertSame(2800, (int) $this->connection->fetchOne('SELECT SUM(amount_cents) FROM fw_refunds WHERE order_id = ?', [$this->order]));
    }

    public function testADoubleClickRefundsOnce(): void
    {
        $results = ParallelProcesses::run(self::REQUEST, [[$this->order, self::PAYMENT, 'dialog'], [$this->order, self::PAYMENT, 'dialog']], ['created', 'existing']);

        self::assertSame(['created', 'existing'], $results);
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM fw_refunds WHERE order_id = ?', [$this->order]));
    }
}
