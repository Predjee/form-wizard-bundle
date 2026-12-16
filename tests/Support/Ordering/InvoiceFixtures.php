<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Ordering;

use Yiggle\Hive\Ordering\Domain\Model\BillingDetails;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Model\OrderLine;
use Yiggle\Hive\Ordering\Domain\Model\OrderLineKind;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;
use Yiggle\Hive\Ordering\Domain\Shop\Iban;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;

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
        $settings->changeCountry(TaxJurisdiction::country('NL'), 'NL123456789B01');

        return $settings;
    }

    /**
     * Two tickets at 21%, a book at 9% and a discount on the tickets: € 20,00 + € 10,00 − € 2,00.
     */
    public static function order(SubmissionInterface $submission, ?CustomerTaxProfile $customer = null, TaxScheme $scheme = TaxScheme::Origin, BillingDetails $billing = new BillingDetails(), \DateTimeImmutable $placedAt = new \DateTimeImmutable('2027-03-01 10:00')): Order
    {
        $standard = new TaxDecision(TaxCategory::Standard, $scheme === TaxScheme::ReverseCharge ? 0 : 210000, TaxJurisdiction::country('NL'), $scheme);
        $reduced = new TaxDecision(TaxCategory::Reduced, $scheme === TaxScheme::ReverseCharge ? 0 : 90000, TaxJurisdiction::country('NL'), $scheme);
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

        return new Order(Submission::of($submission), 'EUR', $lines, $placedAt, customer: $customer ?? new CustomerTaxProfile('NL'), billing: $billing);
    }
}
