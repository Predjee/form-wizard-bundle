<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use Symfony\Component\HttpFoundation\UriSigner;
use Yiggle\FormWizardBundle\Commerce\Application\Invoice\InvoiceLinkGeneratorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\CustomerTaxProfile;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\VatNumberCheck;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Twig\HtmlInvoiceRenderer;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InvoiceFixtures;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Security\TestSecurityChecker;

/**
 * FW-989b: the customer's signed invoice link, the admin download and the escaped HTML invoice.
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
        $this->expectOutputRegex('/NotFoundHttpException/');
        $link = $this->link($this->issue('first'));

        $this->client->request('GET', preg_replace('/fw_sig=[^&]+/', 'fw_sig=' . str_repeat('A', 43), $link) ?? '');

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnotherOrdersInvoiceIsNotFound(): void
    {
        $this->expectOutputRegex('/NotFoundHttpException/');
        $mine = $this->issue('first');
        $theirs = $this->issue('second');
        $link = $this->link($mine);
        $order = $mine->getOrder()?->getId() ?? '';

        $this->client->request('GET', str_replace($mine->getId(), $theirs->getId(), $link));
        self::assertResponseStatusCodeSame(404);

        // Even correctly signed, a link that pairs an invoice with another order opens nothing.
        $signer = self::getContainer()->get('yiggle_form_wizard.uri_signer');
        self::assertInstanceOf(UriSigner::class, $signer);
        $this->client->request('GET', $signer->sign(str_replace($order, $theirs->getOrder()?->getId() ?? '', strtok($link, '?') . '?order=' . $order)));
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnExpiredLinkIsNotFound(): void
    {
        $this->expectOutputRegex('/NotFoundHttpException/');
        $invoice = $this->issue('first');
        $signer = self::getContainer()->get('yiggle_form_wizard.uri_signer');
        self::assertInstanceOf(UriSigner::class, $signer);
        $expired = $signer->sign('http://localhost/_wizard/invoice/' . $invoice->getId() . '?order=' . $invoice->getOrder()?->getId(), new \DateTimeImmutable('-1 minute'));

        $this->client->request('GET', $expired);

        self::assertResponseStatusCodeSame(404);
    }

    public function testTheHtmlInvoiceEscapesCustomerData(): void
    {
        $invoice = $this->issue('first', new CustomerTaxProfile('BE', true, '<script>alert(1)</script> & Co', 'BE0123456789', VatNumberCheck::Confirmed));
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

        $this->client->request('GET', '/admin/api/fw/invoices/' . $invoice->getId());

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('attachment;', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
    }

    public function testEditorsWithoutAccessToTheFormGetForbidden(): void
    {
        $invoice = $this->issue('first');
        $checker = self::getContainer()->get(TestSecurityChecker::class);
        self::assertInstanceOf(TestSecurityChecker::class, $checker);
        $checker->denyObject('form-first');

        $this->client->request('GET', '/admin/api/fw/invoices/' . $invoice->getId());

        self::assertResponseStatusCodeSame(403);
    }

    private function issue(string $name, ?CustomerTaxProfile $customer = null): Invoice
    {
        $this->client->disableReboot();
        $form = new WizardForm('form-' . $name);
        $form->setTitle('Invoice form');
        $submission = new WizardSubmission('submission-' . $name);
        $submission->setForm($form);
        $submission->setStatus(SubmissionStatus::Completed);
        $submission->setReturnUrl('http://localhost/form');
        $order = InvoiceFixtures::order($submission, $customer);
        $order->followPayment(PaymentStatus::Completed, true, new \DateTimeImmutable());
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
