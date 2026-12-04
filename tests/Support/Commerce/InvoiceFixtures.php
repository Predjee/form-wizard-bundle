<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Commerce;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\CustomerTaxProfile;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLine;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLineKind;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\ShopSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Shop\Iban;
use Yiggle\FormWizardBundle\Commerce\Domain\Shop\VatNumber;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxDecision;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxScheme;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Shop settings with every detail an invoice needs, and orders with lines at known rates.
 */
final class InvoiceFixtures
{
    public static function completeShop(): ShopSettings
    {
        $settings = new ShopSettings();
        $settings->changeAddress('Yiggle B.V.', 'Damrak 1', '1012 LG', 'Amsterdam');
        $settings->changeIban(Iban::tryFrom('NL91ABNA0417164300'));
        $settings->changeInvoiceEmail('invoices@example.org');
        $settings->changeCountry('NL', VatNumber::tryFrom('NL123456789B01', 'NL'));

        return $settings;
    }

    /**
     * Two tickets at 21%, a book at 9% and a discount on the tickets: € 20,00 + € 10,00 − € 2,00.
     */
    public static function order(WizardSubmissionInterface $submission, ?CustomerTaxProfile $customer = null, TaxScheme $scheme = TaxScheme::Domestic): Order
    {
        $standard = new TaxDecision(TaxCategory::Standard, $scheme === TaxScheme::ReverseCharge ? 0 : 2100, 'NL', $scheme);
        $reduced = new TaxDecision(TaxCategory::Reduced, $scheme === TaxScheme::ReverseCharge ? 0 : 900, 'NL', $scheme);
        $lines = $scheme === TaxScheme::ReverseCharge
            ? [
                new OrderLine(0, OrderLineKind::Item, 'Ticket', 2, 826, false, 1652, 0, 1652, $standard),
                new OrderLine(1, OrderLineKind::Item, 'Book', 1, 917, false, 917, 0, 917, $reduced),
            ]
            : [
                new OrderLine(0, OrderLineKind::Item, 'Ticket', 2, 1000, true, 1653, 347, 2000, $standard),
                new OrderLine(1, OrderLineKind::Item, 'Book', 1, 1000, true, 917, 83, 1000, $reduced),
                new OrderLine(2, OrderLineKind::Discount, 'Discount', 1, -200, true, -165, -35, -200, $standard),
            ];

        return new Order($submission, 'EUR', $lines, new \DateTimeImmutable('2027-03-01 10:00'), customer: $customer ?? new CustomerTaxProfile('NL'));
    }
}
