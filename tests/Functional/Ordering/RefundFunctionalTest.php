<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Ordering;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Yiggle\Hive\Ordering\Application\Admin\Message\RefundOrderMessage;
use Yiggle\Hive\Ordering\Domain\Model\Invoice;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceType;
use Yiggle\Hive\Ordering\Domain\Model\OrderState;
use Yiggle\Hive\Ordering\Domain\Model\Refund;
use Yiggle\Hive\Ordering\Domain\Model\RefundStatus;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

/**
 * A refund from the admin with the fake provider issues a credit note and mails the customer; a repeated
 * message with the same key refunds nothing more.
 */
final class RefundFunctionalTest extends FunctionalTestCase
{
    use PaidRefundSubmission;

    public function testARefundIssuesACreditNoteAndMailsTheCustomer(): void
    {
        $this->paidSubmission();
        $tickets = $this->ticketLine();

        $refund = $this->refund('dialog-1', [
            $tickets => 1,
        ]);

        self::assertSame(RefundStatus::Refunded, $refund->getStatus());
        self::assertSame(900, $refund->getAmountMinor());
        self::assertSame(OrderState::PartiallyRefunded, $this->order()->getState());
        $documents = $this->documents();
        self::assertSame([InvoiceType::Invoice, InvoiceType::CreditNote], array_map(static fn (Invoice $invoice): InvoiceType => $invoice->getType(), $documents));
        self::assertSame(-900, $documents[1]->getTotalMinor());

        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(TemplatedEmail::class, $mail);
        self::assertSame('Money is on its way back to you', $mail->getSubject());
        self::assertSame('ann@example.test', $mail->getTo()[0]->getAddress());
        self::assertStringContainsString('Download your credit note', (string) $mail->getHtmlBody());
        self::assertStringNotContainsString('Pay now', (string) $mail->getHtmlBody());
    }

    public function testTheRestIsRefundedOnceAndTheSecondRefundMailsAgain(): void
    {
        $this->paidSubmission();
        $this->refund('dialog-1', [
            $this->ticketLine() => 1,
        ]);

        $rest = $this->refund('dialog-2', null);
        $again = $this->refund('dialog-2', null);

        self::assertSame($rest->getId(), $again->getId());
        self::assertSame(1900, $rest->getAmountMinor());
        self::assertSame(OrderState::Refunded, $this->order()->getState());
        self::assertCount(3, $this->documents());
        self::assertEmailCount(2);
        $payment = $this->em->getRepository(SubmissionPayment::class)->findOneBy([
            'providerReference' => self::REFERENCE,
        ]);
        self::assertSame(PaymentStatus::Refunded, $payment?->getStatus());
    }

    /**
     * @param array<int, int>|null $quantities
     */
    private function refund(string $key, ?array $quantities): Refund
    {
        $bus = self::getContainer()->get('sulu_message_bus');
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $refund = $bus->dispatch(new RefundOrderMessage('refund-submission', $key, $quantities))->last(HandledStamp::class)?->getResult();
        self::assertInstanceOf(Refund::class, $refund);

        return $refund;
    }

    private function ticketLine(): int
    {
        $id = $this->order()->getLines()[0]->getId();
        self::assertNotNull($id);

        return $id;
    }
}
