<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Ordering;

use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Ordering\Application\Invoice\Message\IssueMissedInvoices;
use Yiggle\Hive\Ordering\Domain\Model\Invoice;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceMode;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Shared\Application\Check\SetupCheckParameters;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Kernel\InvoicesDisabledTestKernel;
use Yiggle\Hive\Tests\Support\Kernel\Payment\TestPaymentProvider;
use Yiggle\Hive\Tests\Support\Ordering\InvoiceFixtures;

/**
 * Without the invoice switch a paid order completes and issues no invoice, also for a form that once chose to send one.
 */
final class InvoicesDisabledFunctionalTest extends FunctionalTestCase
{
    public function testTheSetupCheckDoesNotAskToRouteTheMissedInvoiceMessage(): void
    {
        $queued = self::getContainer()->getParameter(SetupCheckParameters::QUEUED_MESSAGES);

        self::assertIsArray($queued);
        self::assertNotContains(IssueMissedInvoices::class, $queued);
    }

    public function testAPaidOrderGetsNoInvoice(): void
    {
        $this->client->disableReboot();
        $form = new Form('no-invoice-form');
        $form->rename('No invoice');
        $submission = new Submission($form, 'no-invoice-submission');
        $submission->awaitPayment();
        $this->em->persist($form);
        $this->em->persist($submission);
        $this->em->persist(new SubmissionPayment($submission, 2800, 'EUR', 'test')->recordCheckout('tr_no_invoice'));
        $this->em->persist(new FormPaymentSettings($form, new PaymentSettings(PaymentMode::Online, 'test', invoiceMode: InvoiceMode::OnPayment)));
        $this->em->persist(InvoiceFixtures::order($submission));
        $this->em->persist(InvoiceFixtures::completeShop());
        $this->em->flush();
        $provider = self::getContainer()->get(TestPaymentProvider::class);
        self::assertInstanceOf(TestPaymentProvider::class, $provider);
        $provider->status = PaymentStatus::Completed;

        $this->client->request('POST', '/_hive/webhook/test', [
            'id' => 'tr_no_invoice',
        ]);

        self::assertResponseIsSuccessful();
        $this->em->clear();
        self::assertSame(SubmissionStatus::Completed, $this->em->find(Submission::class, 'no-invoice-submission')?->getStatus());
        self::assertSame(0, $this->em->getRepository(Invoice::class)->count());
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return InvoicesDisabledTestKernel::class;
    }
}
