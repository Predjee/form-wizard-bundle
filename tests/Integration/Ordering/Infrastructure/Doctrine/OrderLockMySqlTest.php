<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Ordering\Infrastructure\Doctrine;

use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Support\Concurrency\MySqlConcurrencyTestCase;
use Yiggle\Hive\Tests\Support\Concurrency\ParallelProcesses;
use Yiggle\Hive\Tests\Support\Ordering\InvoiceFixtures;

/**
 * Two changes of one order at the same moment: OrderRepository::exclusively lets the second see what the first did,
 * so a double click on *Mark as paid…* pays the order once.
 */
final class OrderLockMySqlTest extends MySqlConcurrencyTestCase
{
    private const string REQUEST = __DIR__ . '/../../../../Support/Concurrency/receive-offline-payment.php';

    private string $order;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $form = new Form('form')->rename('Paid on the day');
        $submission = new Submission($form, 'submission');
        $submission->recordAnswers([], SearchText::none(), AnswerKeys::none());
        $submission->complete();
        // An order is paid on its day or later, and the workers pay it today.
        $order = InvoiceFixtures::order($submission, placedAt: new \DateTimeImmutable('today'));
        $this->em->persist($form);
        $this->em->persist($submission);
        $this->em->persist($order);
        $this->em->flush();
        $this->order = $order->getId();
    }

    public function testADoubleClickPaysTheOrderOnce(): void
    {
        $results = ParallelProcesses::run(self::REQUEST, [[$this->order], [$this->order]], ['received', 'already']);

        self::assertSame(['already', 'received'], $results);
        self::assertSame('paid', $this->connection->fetchOne('SELECT state FROM hive_orders WHERE id = ?', [$this->order]));
    }
}
