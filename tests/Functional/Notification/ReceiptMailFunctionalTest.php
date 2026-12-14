<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Notification;

use Twig\Environment;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Receipt\Receipt;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptView;
use Yiggle\Hive\Form\Domain\Vat\VatPart;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class ReceiptMailFunctionalTest extends FunctionalTestCase
{
    public function testMailShowsCostOverviewReferenceAndPaymentStatus(): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $form = new Form('receipt-mail');
        $form->rename('Registration');

        $html = $twig->render('@YiggleHive/notification/mail/form_mail.html.twig', [
            'hiveForm' => $form,
            'fields' => [],
            'introText' => null,
            'showData' => false,
            'receipt' => new Receipt([
                new ReceiptLine('Registration fee', 1000),
                new ReceiptLine('Lunch', 750, groupKey: 'participants', groupTitle: 'Participants', itemTitle: '# 1'),
            ], 1750),
            'currency' => 'EUR',
            'reference' => 'ref-123',
            'paymentStatus' => 'completed',
        ]);

        self::assertStringContainsString('Cost overview', $html);
        self::assertStringContainsString('Registration fee', $html);
        self::assertStringContainsString('Participants', $html);
        self::assertStringContainsString('17.50', $html);
        self::assertStringContainsString('ref-123', $html);
        self::assertStringContainsString('Paid', $html);
    }

    public function testMailWithoutReceiptOrPaymentHasNoOverview(): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $form = new Form('plain-mail');
        $form->rename('Contact');

        $html = $twig->render('@YiggleHive/notification/mail/form_mail.html.twig', [
            'hiveForm' => $form,
            'fields' => [],
            'introText' => null,
            'showData' => false,
            'receipt' => null,
            'currency' => 'EUR',
            'reference' => 'ref-123',
            'paymentStatus' => null,
        ]);

        self::assertStringNotContainsString('Cost overview', $html);
        self::assertStringNotContainsString('ref-123', $html);
    }

    public function testVatRowsAreNamedAsOnTheOrderSummary(): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $reverse = VatPart::forLine(new TaxDecision(TaxCategory::Standard, 0, TaxJurisdiction::country('BE'), TaxScheme::ReverseCharge, taxName: 'vat'), 1000, false);
        $belgian = VatPart::forLine(new TaxDecision(TaxCategory::Standard, 210000, TaxJurisdiction::country('BE'), TaxScheme::Destination, taxName: 'vat'), 1210, true);
        $receipt = new Receipt([
            new ReceiptLine('Course', 1000, vatParts: [$reverse]),
            new ReceiptLine('Book', 1210, vatParts: [$belgian]),
        ], 2210, view: ReceiptView::Business);

        foreach (['html', 'txt'] as $format) {
            $mail = html_entity_decode($twig->render('@YiggleHive/notification/mail/form_mail.' . $format . '.twig', [
                'hiveForm' => new Form('vat-mail'),
                'fields' => [],
                'introText' => null,
                'showData' => false,
                'receipt' => $receipt,
                'currency' => 'EUR',
                'reference' => 'ref-123',
                'paymentStatus' => null,
            ]), \ENT_QUOTES);

            self::assertStringContainsString('VAT reverse-charged', $mail, $format);
            self::assertStringContainsString('you account for the VAT in your own country', $mail, $format);
            self::assertStringContainsString('VAT 21% (Belgium)', $mail, $format);
        }
    }

    public function testAConsumerSeesTheVatTheTotalIncludesAsOnTheOrderSummary(): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $dutch = VatPart::forLine(new TaxDecision(TaxCategory::Standard, 210000, TaxJurisdiction::country('NL'), TaxScheme::Origin, taxName: 'vat'), 1210, true);
        $receipt = new Receipt([new ReceiptLine('Book', 1210, vatParts: [$dutch])], 1210);

        foreach (['html', 'txt'] as $format) {
            $mail = html_entity_decode($twig->render('@YiggleHive/notification/mail/form_mail.' . $format . '.twig', [
                'hiveForm' => new Form('vat-mail'),
                'fields' => [],
                'introText' => null,
                'showData' => false,
                'receipt' => $receipt,
                'currency' => 'EUR',
                'reference' => 'ref-123',
                'paymentStatus' => null,
            ]), \ENT_QUOTES);

            self::assertStringContainsString('Including €2.10 VAT (21%)', $mail, $format);
            self::assertStringNotContainsString('Subtotal excl.', $mail, $format);
        }
    }
}
