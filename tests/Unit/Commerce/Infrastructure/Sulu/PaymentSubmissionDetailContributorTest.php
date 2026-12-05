<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Infrastructure\Sulu;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Refund\OrderRefunds;
use Yiggle\FormWizardBundle\Commerce\Application\Refund\RefundableLines;
use Yiggle\FormWizardBundle\Commerce\Domain\Mail\StatusMailType;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\CustomerTaxProfile;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLine;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLineKind;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\RefundStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\VatNumberCheck;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\PaymentSubmissionDetailContributor;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAccessInterface;
use Yiggle\FormWizardBundle\Form\Domain\Mail\StatusMail;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Shared\Application\Money\MoneyFormatter;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionDetailSection;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryInvoices;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryRefunds;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemorySubmissionPayments;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InvoiceFixtures;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\RecordingRefundProvider;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\RefundFixtures;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Payment\TestPaymentProvider;

final class PaymentSubmissionDetailContributorTest extends TestCase
{
    /**
     * @return iterable<string, array{PaymentStatus, bool, list<array{tone: string, text: string}>}>
     */
    public static function notices(): iterable
    {
        $awaiting = [[
            'tone' => 'pending',
            'text' => 'yiggle_form_wizard.submission.inbox.detail.notice.awaiting_payment',
        ]];
        $stopped = [[
            'tone' => 'problem',
            'text' => 'yiggle_form_wizard.submission.inbox.detail.notice.payment_stopped',
        ]];

        yield 'open with reminder' => [PaymentStatus::Open, true, $awaiting];
        yield 'pending with reminder' => [PaymentStatus::Pending, true, $awaiting];
        yield 'open without reminder' => [PaymentStatus::Open, false, []];
        yield 'failed' => [PaymentStatus::Failed, false, [[
            'tone' => 'problem',
            'text' => 'yiggle_form_wizard.submission.inbox.detail.notice.payment_failed',
        ]]];
        yield 'cancelled' => [PaymentStatus::Cancelled, false, $stopped];
        yield 'expired' => [PaymentStatus::Expired, false, $stopped];
        yield 'paid' => [PaymentStatus::Completed, true, []];
        yield 'refunded' => [PaymentStatus::Refunded, true, []];
    }

    /**
     * @param list<array{tone: string, text: string}> $expected
     */
    #[DataProvider('notices')]
    public function testNoticePerPaymentState(PaymentStatus $status, bool $reminder, array $expected): void
    {
        $submission = $this->submission($reminder);
        $payment = new SubmissionPayment($submission, 1000, 'EUR', 'test');
        $payment->transitionTo($status);

        $notices = array_values(array_filter(
            array_map(static fn (\Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionDetailSection $section): array => $section->toArray(), $this->contributor($payment, null)->sections($submission, 'en')),
            static fn (array $section): bool => $section['type'] === 'notice',
        ));

        self::assertSame($expected, array_map(static fn (array $notice): array => [
            'tone' => $notice['tone'],
            'text' => $notice['text'],
        ], $notices));
    }

    public function testPendingVatNumberCheckIsANotice(): void
    {
        $submission = $this->submission(false);
        $order = new Order($submission, 'EUR', [new OrderLine(0, OrderLineKind::Item, 'Ticket', 1, 1000, true, 1000, 0, 1000)], new \DateTimeImmutable(), customer: new CustomerTaxProfile('BE', true, vatNumber: 'BE0123456789', vatNumberCheck: VatNumberCheck::Pending));

        $types = array_map(static fn (\Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionDetailSection $section): string => $section->type->value, $this->contributor(null, $order)->sections($submission, 'en'));

        self::assertSame(['notice', 'money'], $types);
    }

    public function testTheOrdersInvoicesAreDocumentsWithADownloadPath(): void
    {
        $submission = $this->submission(false);
        $order = InvoiceFixtures::order($submission);
        $invoices = new InMemoryInvoices();
        $invoices->issued[] = Invoice::forOrder($order, InvoiceFixtures::completeShop(), '2027-00001', new \DateTimeImmutable('2027-03-01'));
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => '/admin/api/fw/invoices/' . $parameters['id']);
        $payments = $this->createStub(SubmissionPaymentRepositoryInterface::class);
        $orders = $this->createStub(OrderRepositoryInterface::class);
        $orders->method('findBySubmission')->willReturn($order);
        $contributor = new PaymentSubmissionDetailContributor($payments, $orders, new MoneyFormatter(), new IdentityTranslator(), $invoices, $urls);

        $sections = array_map(static fn (SubmissionDetailSection $section): array => $section->toArray(), $contributor->sections($submission, 'en'));
        $documents = array_column($sections, null, 'type')['documents'];

        self::assertSame([[
            'label' => 'yiggle_form_wizard.submission.inbox.detail.document.invoice',
            'href' => '/admin/api/fw/invoices/' . $invoices->issued[0]->getId(),
        ]], $documents['items']);
    }

    public function testNoMoneySectionWithoutAnOrder(): void
    {
        $submission = $this->submission(false);

        self::assertSame([], $this->contributor(null, null)->sections($submission, 'en'));
    }

    public function testAPaidOrderOffersTheRefundDialogToAnEditorWhoMayRefund(): void
    {
        $money = $this->refundMoney(new RecordingRefundProvider(), true);

        self::assertSame([[
            'key' => 'refund',
            'dialog' => 'refund',
        ]], array_map(static fn (array $action): array => [
            'key' => $action['key'],
            'dialog' => $action['dialog'],
        ], $money['actions']));
        self::assertNull($money['refundHint']);
    }

    public function testAnEditorWhoMayNotRefundGetsNoRefundAction(): void
    {
        $money = $this->refundMoney(new RecordingRefundProvider(), false);

        self::assertSame([], $money['actions']);
    }

    public function testAProviderThatCannotRefundHidesTheActionAndSaysWhereToRefund(): void
    {
        $money = $this->refundMoney(new TestPaymentProvider(), true);

        self::assertSame([], $money['actions']);
        self::assertSame('yiggle_form_wizard.submission.inbox.detail.refund_elsewhere', $money['refundHint']);
    }

    public function testRefundsShowPerLineAndMoneyOnItsWayIsANotice(): void
    {
        [$order, $payment] = RefundFixtures::paidOrder();
        $provider = new RecordingRefundProvider();
        $refunds = new InMemoryRefunds();
        $orderRefunds = $this->orderRefunds($provider, $refunds, $payment);
        $orderRefunds->refund($order, [
            RefundFixtures::TICKETS => 1,
        ], 'dialog-1');
        $provider->answer = RefundStatus::Pending;
        $orderRefunds->refund($order, [
            RefundFixtures::BOOK => 1,
        ], 'dialog-2');

        $sections = $this->refundSections($order, $payment, $orderRefunds, $refunds, true);

        self::assertSame(['notice', 'money'], array_column($sections, 'type'));
        self::assertSame('pending', $sections[0]['tone']);
        self::assertSame(['yiggle_form_wizard.submission.inbox.detail.line_refunded_count', null, null], array_column($sections[1]['lines'], 'refunded'));
        self::assertNotNull($sections[1]['refunded']);
        self::assertSame(['refund'], array_column($sections[1]['actions'], 'key'), 'One ticket is still left to refund.');
    }

    /**
     * @return array<string, mixed>
     */
    private function refundMoney(PaymentProviderInterface $provider, bool $granted): array
    {
        [$order, $payment] = RefundFixtures::paidOrder();
        $refunds = new InMemoryRefunds();
        $sections = $this->refundSections($order, $payment, $this->orderRefunds($provider, $refunds, $payment), $refunds, $granted);

        return array_column($sections, null, 'type')['money'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function refundSections(Order $order, SubmissionPayment $payment, OrderRefunds $orderRefunds, InMemoryRefunds $refunds, bool $granted): array
    {
        $payments = $this->createStub(SubmissionPaymentRepositoryInterface::class);
        $payments->method('latestOf')->willReturn($payment);
        $orders = $this->createStub(OrderRepositoryInterface::class);
        $orders->method('findBySubmission')->willReturn($order);
        $access = $this->createStub(FormAccessInterface::class);
        $access->method('isGranted')->willReturn($granted);
        $contributor = new PaymentSubmissionDetailContributor($payments, $orders, new MoneyFormatter(), new IdentityTranslator(), orderRefunds: $orderRefunds, refundableLines: new RefundableLines($refunds), formAccess: $access);

        return array_map(
            static fn (SubmissionDetailSection $section): array => $section->toArray(static fn (): string => '/admin/api/fw/submissions/refund-submission/refund'),
            $contributor->sections($order->getSubmission(), 'en'),
        );
    }

    private function orderRefunds(PaymentProviderInterface $provider, InMemoryRefunds $refunds, SubmissionPayment $payment): OrderRefunds
    {
        $registry = $this->createStub(PaymentProviderRegistryInterface::class);
        $registry->method('get')->willReturn($provider);

        return new OrderRefunds($refunds, InMemorySubmissionPayments::with($payment), $registry, new EventDispatcher(), new MockClock('2027-03-02 09:00'));
    }

    private function submission(bool $reminder): WizardSubmission
    {
        $form = new WizardForm('form');
        $form->setMailSettings($form->getMailSettings()->withStatusMail(StatusMailType::PaymentReminder, new StatusMail(enabled: $reminder, afterHours: 24)));
        $submission = new WizardSubmission('submission');
        $submission->setForm($form);

        return $submission;
    }

    private function contributor(?SubmissionPayment $payment, ?Order $order): PaymentSubmissionDetailContributor
    {
        $payments = $this->createStub(SubmissionPaymentRepositoryInterface::class);
        $payments->method('latestOf')->willReturn($payment);
        $orders = $this->createStub(OrderRepositoryInterface::class);
        $orders->method('findBySubmission')->willReturn($order);

        return new PaymentSubmissionDetailContributor($payments, $orders, new MoneyFormatter(), new IdentityTranslator());
    }
}
