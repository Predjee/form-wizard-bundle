<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Ordering;

use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;

/**
 * The paid order of InvoiceFixtures (two tickets, a book, a discount on the tickets: € 28,00), with the line ids the
 * database would give it: 1 for the tickets, 2 for the book, 3 for the discount.
 */
final class RefundFixtures
{
    public const int TICKETS = 1;

    public const int BOOK = 2;

    /**
     * @return array{Order, SubmissionPayment}
     */
    public static function paidOrder(string $provider = 'test'): array
    {
        $form = new Form('refund-form');
        $form->rename('Workshop');
        $submission = new Submission($form, 'refund-submission');
        $submission->recordAnswers([], SearchText::none(), AnswerKeys::none());
        $order = InvoiceFixtures::order($submission);
        foreach ($order->getLines() as $index => $line) {
            new \ReflectionProperty($line, 'id')->setValue($line, $index + 1);
        }
        $payment = new SubmissionPayment($submission, 2800, 'EUR', $provider, 'payment');
        $payment->recordCheckout('tr_paid');
        $payment->transitionTo(PaymentStatus::Completed);
        $order->followPayment(PaymentStatus::Completed, true, new \DateTimeImmutable('2027-03-01 10:05'));

        return [$order, $payment];
    }
}
