<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Ordering;

use Yiggle\Hive\Form\Domain\Mail\StatusMail;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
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
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;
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
