<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Ordering;

use Yiggle\Hive\Ordering\Domain\Model\Invoice;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceType;
use Yiggle\Hive\Ordering\Domain\Model\OrderState;
use Yiggle\Hive\Ordering\Domain\Model\Refund;
use Yiggle\Hive\Payment\Application\ProviderPayment;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

/**
 * Money that goes back in the payment provider's dashboard reaches the bundle through the provider's webhook: a
 * partial refund gets its credit note, a chargeback shows in the inbox.
 */
final class ProviderMoneyChangesFunctionalTest extends FunctionalTestCase
{
    use PaidRefundSubmission;

    public function testAPartialRefundInTheDashboardIssuesACreditNoteForThatAmountOnce(): void
    {
        $this->paidSubmission();
        $this->provider()->report(self::REFERENCE, new ProviderPayment(PaymentStatus::Completed, refundedMinor: 500));

        $this->webhook();
        $this->webhook();

        self::assertSame(OrderState::PartiallyRefunded, $this->order()->getState());
        $refunds = $this->em->getRepository(Refund::class)->findAll();
        self::assertCount(1, $refunds);
        self::assertTrue($refunds[0]->isMadeAtProvider());
        self::assertSame(500, $refunds[0]->getAmountMinor());
        $documents = $this->documents();
        self::assertSame([InvoiceType::Invoice, InvoiceType::CreditNote], array_map(static fn (Invoice $invoice): InvoiceType => $invoice->getType(), $documents));
        self::assertSame(-500, $documents[1]->getTotalMinor());
    }

    public function testTheRestRefundedInTheDashboardLaterIsCreditedToo(): void
    {
        $this->paidSubmission();
        $this->provider()->report(self::REFERENCE, new ProviderPayment(PaymentStatus::Completed, refundedMinor: 500));
        $this->webhook();

        $this->provider()->report(self::REFERENCE, new ProviderPayment(PaymentStatus::Refunded, refundedMinor: 2800));
        $this->webhook();

        self::assertSame(OrderState::Refunded, $this->order()->getState());
        $documents = $this->documents();
        self::assertCount(3, $documents);
        self::assertSame(-2800, $documents[1]->getTotalMinor() + $documents[2]->getTotalMinor());
    }

    public function testAChargebackShowsInTheInboxAndIsToDoAgain(): void
    {
        $this->paidSubmission();
        $submission = $this->em->find(Submission::class, 'refund-submission') ?? self::fail('No submission.');
        $submission->getForm()->followUpSubmissions(true);
        $submission->markHandled(new \DateTimeImmutable());
        $this->em->flush();
        $this->provider()->report(self::REFERENCE, new ProviderPayment(PaymentStatus::Completed, chargedBackMinor: 2800));

        $this->webhook();

        self::assertSame(OrderState::ChargedBack, $this->order()->getState());
        $payment = $this->em->getRepository(SubmissionPayment::class)->findOneBy([
            'providerReference' => self::REFERENCE,
        ]) ?? self::fail('No payment.');
        $this->em->refresh($payment);
        self::assertSame(PaymentStatus::ChargedBack, $payment->getStatus());
        self::assertSame(2800, $payment->getChargedBackMinor());
        self::assertEmailCount(0);

        foreach (['charged_back', 'to_do'] as $chip) {
            $this->client->request('GET', '/admin/api/hive/forms/refund-wizard/submissions?chip=' . $chip);
            self::assertResponseIsSuccessful();
            $json = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($json);
            self::assertSame(['refund-submission'], array_column($json['_embedded']['hive_submissions'], 'id'), $chip);
        }
    }

    private function webhook(): void
    {
        $this->client->disableReboot();
        $this->client->request('POST', '/_hive/webhook/' . FakePaymentProvider::ALIAS, [
            'id' => self::REFERENCE,
        ]);
        self::assertResponseIsSuccessful();
    }

    private function provider(): FakePaymentProvider
    {
        $provider = self::getContainer()->get(FakePaymentProvider::class);
        self::assertInstanceOf(FakePaymentProvider::class, $provider);

        return $provider;
    }
}
