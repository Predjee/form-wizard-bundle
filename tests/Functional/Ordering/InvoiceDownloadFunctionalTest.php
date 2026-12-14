<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Ordering;

use Symfony\Component\HttpFoundation\UriSigner;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Ordering\Application\Invoice\InvoiceLinkGeneratorInterface;
use Yiggle\Hive\Ordering\Domain\Model\Invoice;
use Yiggle\Hive\Ordering\Infrastructure\Twig\HtmlInvoiceRenderer;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;
use Yiggle\Hive\Tax\Domain\Model\TaxIdCheck;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Kernel\Security\TestSecurityChecker;
use Yiggle\Hive\Tests\Support\Ordering\InvoiceFixtures;

/**
 * The customer's signed invoice link, the admin download and the escaped HTML invoice.
 */
final class InvoiceDownloadFunctionalTest extends FunctionalTestCase
{
    public function testTheSignedLinkOpensTheInvoiceAsPdf(): void
    {
        $invoice = $this->issue('first');

        $this->client->request('GET', $this->link($invoice));

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringStartsWith('%PDF', (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
    }

    public function testATamperedSignatureIsNotFound(): void
    {
        $this->expectLoggedErrors('/NotFoundHttpException/');
        $link = $this->link($this->issue('first'));

        $this->client->request('GET', preg_replace('/hive_sig=[^&]+/', 'hive_sig=' . str_repeat('A', 43), $link) ?? '');

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnotherOrdersInvoiceIsNotFound(): void
    {
        $this->expectLoggedErrors('/NotFoundHttpException/', '/NotFoundHttpException/');
        $mine = $this->issue('first');
        $theirs = $this->issue('second');
        $link = $this->link($mine);
        $order = $mine->getOrder()?->getId() ?? '';

        $this->client->request('GET', str_replace($mine->getId(), $theirs->getId(), $link));
        self::assertResponseStatusCodeSame(404);

        // Even correctly signed, a link that pairs an invoice with another order opens nothing.
        $signer = self::getContainer()->get('yiggle_hive.uri_signer');
        self::assertInstanceOf(UriSigner::class, $signer);
        $this->client->request('GET', $signer->sign(str_replace($order, $theirs->getOrder()?->getId() ?? '', strtok($link, '?') . '?order=' . $order)));
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnExpiredLinkIsNotFound(): void
    {
        $this->expectLoggedErrors('/NotFoundHttpException/');
        $invoice = $this->issue('first');
        $signer = self::getContainer()->get('yiggle_hive.uri_signer');
        self::assertInstanceOf(UriSigner::class, $signer);
        $expired = $signer->sign('http://localhost/_hive/invoice/' . $invoice->getId() . '?order=' . $invoice->getOrder()?->getId(), new \DateTimeImmutable('-1 minute'));

        $this->client->request('GET', $expired);

        self::assertResponseStatusCodeSame(404);
    }

    public function testTheHtmlInvoiceEscapesCustomerData(): void
    {
        $invoice = $this->issue('first', new CustomerTaxProfile('BE', true, '<script>alert(1)</script> & Co', 'BE0123456789', TaxIdCheck::Verified));
        $renderer = self::getContainer()->get(HtmlInvoiceRenderer::class);
        self::assertInstanceOf(HtmlInvoiceRenderer::class, $renderer);

        $html = $renderer->render($invoice, 'en')->content;

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; &amp; Co', $html);
        self::assertStringContainsString($invoice->getNumber(), $html);
    }

    public function testEditorsDownloadTheInvoiceFromTheInbox(): void
    {
        $invoice = $this->issue('first');

        $this->client->request('GET', '/admin/api/hive/invoices/' . $invoice->getId());

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('attachment;', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
    }

    public function testEditorsWithoutAccessToTheFormGetForbidden(): void
    {
        $invoice = $this->issue('first');
        $checker = self::getContainer()->get(TestSecurityChecker::class);
        self::assertInstanceOf(TestSecurityChecker::class, $checker);
        $checker->denyObject('form-first');

        $this->client->request('GET', '/admin/api/hive/invoices/' . $invoice->getId());

        self::assertResponseStatusCodeSame(403);
    }

    private function issue(string $name, ?CustomerTaxProfile $customer = null): Invoice
    {
        $this->client->disableReboot();
        $form = new Form('form-' . $name);
        $form->rename('Invoice form');
        $submission = new Submission($form, 'submission-' . $name);
        $submission->returnTo('http://localhost/form');
        $submission->complete();
        $order = InvoiceFixtures::order($submission, $customer);
        $payment = new SubmissionPayment($submission, 2800, 'EUR', 'test');
        $payment->transitionTo(PaymentStatus::Completed);
        $order->followPayment($payment, true, new \DateTimeImmutable());
        $invoice = Invoice::forOrder($order, InvoiceFixtures::completeShop(), '2027-0000' . ($name === 'first' ? '1' : '2'), new \DateTimeImmutable());
        $this->em->persist($form);
        $this->em->persist($submission);
        $this->em->persist($order);
        $this->em->persist($invoice);
        $this->em->flush();

        return $invoice;
    }

    private function link(Invoice $invoice): string
    {
        $links = self::getContainer()->get(InvoiceLinkGeneratorInterface::class);
        self::assertInstanceOf(InvoiceLinkGeneratorInterface::class, $links);
        $link = $links->generate($invoice);
        self::assertNotNull($link);

        return $link;
    }
}
