<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Mail;

use Twig\Environment;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\ReceiptLine;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceipt;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

final class ReceiptMailFunctionalTest extends FunctionalTestCase
{
    public function testMailShowsCostOverviewReferenceAndPaymentStatus(): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $wizard = new WizardForm('receipt-mail');
        $wizard->setTitle('Registration');

        $html = $twig->render('@YiggleFormWizard/mail/emails/wizard_mail.html.twig', [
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

        $html = $twig->render('@YiggleFormWizard/mail/emails/wizard_mail.html.twig', [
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
}
