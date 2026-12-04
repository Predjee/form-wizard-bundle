<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Infrastructure\Sulu;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\FormWizardBundle\Commerce\Domain\Mail\StatusMailType;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\CustomerTaxProfile;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLine;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLineKind;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\VatNumberCheck;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\PaymentSubmissionDetailContributor;
use Yiggle\FormWizardBundle\Form\Domain\Mail\StatusMail;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Shared\Application\Money\MoneyFormatter;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionDetailSection;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryInvoices;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InvoiceFixtures;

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
