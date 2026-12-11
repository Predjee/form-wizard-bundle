<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Ordering\Infrastructure\Doctrine;

use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Support\Concurrency\MySqlConcurrencyTestCase;
use Yiggle\Hive\Tests\Support\Concurrency\ParallelProcesses;
use Yiggle\Hive\Tests\Support\Ordering\InvoiceFixtures;

/**
 * Two refunds of the same order at the same moment: the order row lock in RefundRepository::reserve lets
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

        $form = new Form('form')->rename('Paid form');
        $submission = new Submission($form, 'submission');
        $submission->recordAnswers([], SearchText::none(), AnswerKeys::none());
        $submission->complete();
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
        self::assertSame(2800, (int) $this->connection->fetchOne('SELECT SUM(amount_cents) FROM hive_refunds WHERE order_id = ?', [$this->order]));
    }

    public function testADoubleClickRefundsOnce(): void
    {
        $results = ParallelProcesses::run(self::REQUEST, [[$this->order, self::PAYMENT, 'dialog'], [$this->order, self::PAYMENT, 'dialog']], ['created', 'existing']);

        self::assertSame(['created', 'existing'], $results);
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM hive_refunds WHERE order_id = ?', [$this->order]));
    }
}
