<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Ordering;

use Yiggle\Hive\Form\Domain\Mail\StatusMail;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Ordering\Domain\Model\Invoice;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceMode;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Model\OrderState;
use Yiggle\Hive\Payment\Application\PaymentStatusProcessor;
use Yiggle\Hive\Payment\Domain\Mail\StatusMailType;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Support\Ordering\InvoiceFixtures;

/**
 * The submission "refund-submission" of the form "refund-wizard", paid with the fake provider: two tickets and a book
 * with a discount (€ 28,00), an invoice, and the refund mail switched on.
 */
trait PaidRefundSubmission
{
    private const string REFERENCE = 'fake_refund_test';

    private function paidSubmission(): void
    {
        $form = new Form('refund-wizard');
        $form->rename('Workshop');
        $step = new Step('contact');
        $form->addStep($step);
        $field = new Field('email-field');
        $field->rename('email');
        $field->relabel('E-mail');
        $field->changeType('email');
        $step->addStepField(new StepField($step, $field));
        $form->changeMailSettings($form->getMailSettings()
            ->withFromEmail('shop@example.test')
            ->withCustomerEmailToField('email')
            ->withDisableAdminMails(true)
            ->withDisableCustomerMails(true)
            ->withStatusMail(StatusMailType::PaymentRefunded, new StatusMail(true)));
        $submission = new Submission($form, 'refund-submission');
        $submission->recordAnswers([
            'contact' => [
                'email' => 'ann@example.test',
            ],
        ], SearchText::none(), AnswerKeys::none());
        $submission->returnTo('https://shop.example/workshop');
        $submission->awaitPayment();
        // The links in the customer's mails point back to the site the form was filled in on.
        $payment = new SubmissionPayment($submission, 2800, 'EUR', FakePaymentProvider::ALIAS)->recordCheckout(self::REFERENCE);
        $this->em->persist($form);
        $this->em->persist($submission);
        $this->em->persist($payment);
        $this->em->persist(new FormPaymentSettings($form, new PaymentSettings(PaymentMode::Online, FakePaymentProvider::ALIAS, invoiceMode: InvoiceMode::OnPayment)));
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
