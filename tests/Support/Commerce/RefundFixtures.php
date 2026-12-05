<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Commerce;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;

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
        $form = new WizardForm('refund-form');
        $form->setTitle('Workshop');
        $submission = new WizardSubmission('refund-submission');
        $submission->setForm($form)->setData([]);
        $order = InvoiceFixtures::order($submission);
        foreach ($order->getLines() as $index => $line) {
            new \ReflectionProperty($line, 'id')->setValue($line, $index + 1);
        }
        $payment = new SubmissionPayment($submission, 2800, 'EUR', $provider, 'payment');
        $payment->setProviderReference('tr_paid');
        $payment->transitionTo(PaymentStatus::Completed);
        $order->followPayment(PaymentStatus::Completed, true, new \DateTimeImmutable('2027-03-01 10:05'));

        return [$order, $payment];
    }
}
