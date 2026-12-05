<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Message\RefundOrderMessage;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentStatusProcessor;
use Yiggle\FormWizardBundle\Commerce\Domain\Mail\StatusMailType;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\FormPaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\InvoiceMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\InvoiceType;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderState;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Refund;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\RefundStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\FormWizardBundle\Form\Domain\Mail\StatusMail;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InvoiceFixtures;

/**
 * FW-990a: a refund from the admin with the fake provider issues a credit note and mails the customer; a repeated
 * message with the same key refunds nothing more.
 */
final class RefundFunctionalTest extends FunctionalTestCase
{
    private const string REFERENCE = 'fake_refund_test';

    public function testARefundIssuesACreditNoteAndMailsTheCustomer(): void
    {
        $this->paidSubmission();
        $tickets = $this->ticketLine();

        $refund = $this->refund('dialog-1', [
            $tickets => 1,
        ]);

        self::assertSame(RefundStatus::Refunded, $refund->getStatus());
        self::assertSame(900, $refund->getAmountCents());
        self::assertSame(OrderState::PartiallyRefunded, $this->order()->getState());
        $documents = $this->documents();
        self::assertSame([InvoiceType::Invoice, InvoiceType::CreditNote], array_map(static fn (Invoice $invoice): InvoiceType => $invoice->getType(), $documents));
        self::assertSame(-900, $documents[1]->getTotalCents());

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
        self::assertSame(1900, $rest->getAmountCents());
        self::assertSame(OrderState::Refunded, $this->order()->getState());
        self::assertCount(3, $this->documents());
        self::assertEmailCount(2);
        $payment = $this->em->getRepository(SubmissionPayment::class)->findOneBy([
            'providerReference' => self::REFERENCE,
        ]);
        self::assertSame(PaymentStatus::Refunded, $payment?->getStatus());
    }

    private function paidSubmission(): void
    {
        $form = new WizardForm('refund-wizard');
        $form->setTitle('Workshop');
        $step = new WizardStep('contact');
        $form->addStep($step);
        $field = new WizardField('email-field');
        $field->setName('email');
        $field->setLabel('E-mail');
        $field->setType('email');
        $step->addStepField(new WizardStepField($step, $field));
        $form->setMailSettings($form->getMailSettings()
            ->withFromEmail('shop@example.test')
            ->withCustomerEmailToField('email')
            ->withDisableAdminMails(true)
            ->withDisableCustomerMails(true)
            ->withStatusMail(StatusMailType::PaymentRefunded, new StatusMail(true)));
        $submission = new WizardSubmission('refund-submission');
        // The links in the customer's mails point back to the site the form was filled in on.
        $submission->setReturnUrl('https://shop.example/workshop');
        $submission->setForm($form)->setStatus(SubmissionStatus::AwaitingPayment)->setData([
            'contact' => [
                'email' => 'ann@example.test',
            ],
        ]);
        $payment = new SubmissionPayment($submission, 2800, 'EUR', FakePaymentProvider::ALIAS)->setProviderReference(self::REFERENCE);
        $this->em->persist($form);
        $this->em->persist($submission);
        $this->em->persist($payment);
        $this->em->persist(new FormPaymentSettings($form, new PaymentSettings(PaymentMode::Required, FakePaymentProvider::ALIAS, invoiceMode: InvoiceMode::OnPayment)));
        $this->em->persist(InvoiceFixtures::order($submission));
        $this->em->persist(InvoiceFixtures::completeShop());
        $this->em->flush();

        $provider = self::getContainer()->get(FakePaymentProvider::class);
        self::assertInstanceOf(FakePaymentProvider::class, $provider);
        $provider->choose(self::REFERENCE, PaymentStatus::Completed);
        $processor = self::getContainer()->get(PaymentStatusProcessor::class);
        self::assertInstanceOf(PaymentStatusProcessor::class, $processor);
        self::assertSame(PaymentStatus::Completed, $processor->processByTransactionId(FakePaymentProvider::ALIAS, self::REFERENCE));
        self::assertSame(OrderState::Paid, $this->order()->getState());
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

    private function order(): Order
    {
        $order = $this->em->getRepository(Order::class)->findOneBy([
            'submission' => 'refund-submission',
        ]);
        self::assertInstanceOf(Order::class, $order);
        $this->em->refresh($order);

        return $order;
    }

    /**
     * @return list<Invoice>
     */
    private function documents(): array
    {
        /** @var list<Invoice> $documents */
        $documents = $this->em->getRepository(Invoice::class)->findBy([], [
            'number' => 'ASC',
        ]);

        return $documents;
    }
}
