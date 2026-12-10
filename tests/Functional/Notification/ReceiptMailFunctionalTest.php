<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Notification;

use Twig\Environment;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Form\Domain\Receipt\WizardReceipt;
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

        $wizard = new WizardForm('receipt-mail');
        $wizard->setTitle('Registration');

        $html = $twig->render('@YiggleHive/notification/mail/wizard_mail.html.twig', [
            'wizard' => $wizard,
            'fields' => [],
            'introText' => null,
            'showData' => false,
            'receipt' => new WizardReceipt([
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

        $wizard = new WizardForm('plain-mail');
        $wizard->setTitle('Contact');

        $html = $twig->render('@YiggleHive/notification/mail/wizard_mail.html.twig', [
            'wizard' => $wizard,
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
        $reverse = VatPart::forLine(new TaxDecision(TaxCategory::Standard, 0, TaxJurisdiction::country('BE'), TaxScheme::ReverseCharge), 1000, false);
        $belgian = VatPart::forLine(new TaxDecision(TaxCategory::Standard, 210000, TaxJurisdiction::country('BE'), TaxScheme::Destination), 1210, true);
        $receipt = new WizardReceipt([
            new ReceiptLine('Course', 1000, vatParts: [$reverse]),
            new ReceiptLine('Book', 1210, vatParts: [$belgian]),
        ], 2210);

        foreach (['html', 'txt'] as $format) {
            $mail = html_entity_decode($twig->render('@YiggleHive/notification/mail/wizard_mail.' . $format . '.twig', [
                'wizard' => new WizardForm('vat-mail'),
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
}
