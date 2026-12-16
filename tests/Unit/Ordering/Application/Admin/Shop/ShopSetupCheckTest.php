<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Ordering\Application\Admin\Shop;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Yiggle\Hive\Ordering\Application\Admin\Shop\ShopSetupCheck;
use Yiggle\Hive\Ordering\Application\Admin\Shop\ShopSetupIssue;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceMode;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;
use Yiggle\Hive\Ordering\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Ordering\Domain\Shop\Iban;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Tax\Application\Admin\SellerTaxRateSchedule;
use Yiggle\Hive\Tax\Application\Sales;
use Yiggle\Hive\Tax\Application\TaxRates;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;
use Yiggle\Hive\Tax\Domain\Model\TaxRateEntry;
use Yiggle\Hive\Tests\Support\Tax\InMemoryTaxRateEntries;

/**
 * The shop setup check and the rates screen read the same schedule: bundled rates plus the administrator's.
 */
final class ShopSetupCheckTest extends TestCase
{
    private const string TODAY = '2027-03-01';

    /**
     * NL standard 21% since 2012, a bundled change to 22% on 2027-04-01 (31 days away) and one to 23% in 2028;
     * reduced 9%.
     */
    private const array BUNDLED = [
        'NL' => [
            'standard' => [
                [
                    'since' => '2012-10-01',
                    'rate' => 2100,
                ],
                [
                    'since' => '2027-04-01',
                    'rate' => 2200,
                ],
                [
                    'since' => '2028-01-01',
                    'rate' => 2300,
                ],
            ],
            'reduced' => [
                [
                    'since' => '2019-01-01',
                    'rate' => 900,
                ],
            ],
        ],
    ];

    public function testCompleteDetailsAndBundledRatesOnlyAnnounceAChangeWithin60Days(): void
    {
        $issues = $this->check([], $this->complete())->issues();

        self::assertEquals([ShopSetupIssue::rateChangeComing(TaxCategory::Standard, '21', '22', new \DateTimeImmutable('2027-04-01'))], $issues);
    }

    public function testWithoutInvoicesNoDetailIsMissing(): void
    {
        $issues = $this->check([], new ShopSettings(), invoices: false)->issues();

        self::assertNotContains(ShopSetupIssue::MISSING_DETAILS, array_map(static fn (ShopSetupIssue $issue): string => $issue->type, $issues));
    }

    public function testMissingDetailsAreNamed(): void
    {
        $issues = $this->check([], new ShopSettings())->issues();

        self::assertSame(ShopSetupIssue::MISSING_DETAILS, $issues[0]->type);
        self::assertSame(['companyName', 'address', 'postalCode', 'city', 'iban', 'invoiceEmail', 'taxNumber'], $issues[0]->settings);
    }

    public function testAFormThatSendsNoInvoicesDoesNotAskForBusinessDetails(): void
    {
        $form = new PaymentSettings();

        self::assertNotContains(ShopSetupIssue::MISSING_DETAILS, array_column($this->check([], new ShopSettings())->issues($form), 'type'));
        self::assertNotContains(ShopSetupIssue::MISSING_DETAILS, array_column($this->check([], new ShopSettings())->issues($form->withInvoiceMode(InvoiceMode::OnPayment)), 'type'), 'Invoices only go out on an online payment.');
        self::assertContains(ShopSetupIssue::MISSING_DETAILS, array_column($this->check([], new ShopSettings())->issues($form->withPaymentMode(PaymentMode::Online)->withInvoiceMode(InvoiceMode::OnPayment)), 'type'));
    }

    public function testAFormWithoutVatOnItsPricesHasNoVatIssues(): void
    {
        $sales = new Sales(Buyers::ConsumersAndBusinesses, SalesRegion::Abroad, [SupplyKind::Admission, SupplyKind::Service]);

        self::assertSame([], $this->check([], $this->complete())->issues(new PaymentSettings(), $sales, []));
    }

    public function testOnlyTheKindsOfVatAFormUsesAnnounceRateChanges(): void
    {
        $issues = $this->check([new TaxRateEntry('NL', TaxCategory::Reduced, 80000, new \DateTimeImmutable('2027-01-01'))], $this->complete())->issues(null, null, [TaxCategory::Reduced]);

        self::assertEquals([ShopSetupIssue::rateOverridden(TaxCategory::Reduced, '8', '9')], $issues);
    }

    public function testAnOwnRateInForceThatDiffersFromTheOfficialOneIsNamed(): void
    {
        $issues = $this->check([new TaxRateEntry('NL', TaxCategory::Reduced, 80000, new \DateTimeImmutable('2027-01-01'))], $this->complete())->issues();

        self::assertContainsEquals(ShopSetupIssue::rateOverridden(TaxCategory::Reduced, '8', '9'), $issues);
    }

    public function testAnOwnRateThatReplacesABundledChangeIsNamedInsteadOfTheChange(): void
    {
        $issues = $this->check([new TaxRateEntry('NL', TaxCategory::Standard, 215000, new \DateTimeImmutable('2027-04-01'))], $this->complete())->issues();

        self::assertEquals([ShopSetupIssue::rateChangeOverridden(TaxCategory::Standard, '21.5', '22', new \DateTimeImmutable('2027-04-01'))], $issues);
    }

    public function testAnOwnRateEqualToTheBundledChangeIsNoIssueButTheChangeIsStillAnnounced(): void
    {
        $issues = $this->check([new TaxRateEntry('NL', TaxCategory::Standard, 220000, new \DateTimeImmutable('2027-04-01'))], $this->complete())->issues();

        self::assertEquals([ShopSetupIssue::rateChangeComing(TaxCategory::Standard, '21', '22', new \DateTimeImmutable('2027-04-01'))], $issues);
    }

    public function testASellerWithoutVatHasNoRateIssues(): void
    {
        $settings = $this->complete();
        $settings->changeTaxStatus(false);

        self::assertSame([], $this->check([new TaxRateEntry('NL', TaxCategory::Reduced, 80000, new \DateTimeImmutable('2027-01-01'))], $settings)->issues());
    }

    public function testTheScreenShowsTheRateInForceAndTheChangesToCome(): void
    {
        $entries = new InMemoryTaxRateEntries([
            new TaxRateEntry('NL', TaxCategory::Standard, 215000, new \DateTimeImmutable('2027-04-01')),
            new TaxRateEntry('NL', TaxCategory::Reduced, 80000, new \DateTimeImmutable('2027-01-01')),
        ]);
        $schedule = new SellerTaxRateSchedule(new TaxRates($entries, self::BUNDLED), new MockClock(self::TODAY));

        self::assertSame([
            [
                'category' => 'standard',
                'current' => [
                    'id' => null,
                    'rate' => '21',
                    'since' => '2012-10-01',
                    'setByYou' => false,
                    'removable' => false,
                ],
                'upcoming' => [
                    [
                        'id' => 1,
                        'rate' => '21.5',
                        'since' => '2027-04-01',
                        'setByYou' => true,
                        'removable' => true,
                    ],
                    [
                        'id' => null,
                        'rate' => '23',
                        'since' => '2028-01-01',
                        'setByYou' => false,
                        'removable' => false,
                    ],
                ],
            ],
            [
                'category' => 'reduced',
                'current' => [
                    'id' => 2,
                    'rate' => '8',
                    'since' => '2027-01-01',
                    'setByYou' => true,
                    'removable' => false,
                ],
                'upcoming' => [],
            ],
        ], $schedule->of('NL'));
    }

    public function testAFormSellingToEuBusinessesAsksForTheVatNumberCheck(): void
    {
        $settings = $this->complete();
        $form = new PaymentSettings();
        $kinds = [SupplyKind::Admission, SupplyKind::Service];
        $issues = fn (Sales $sales): array => $this->check([], $settings)->issues($form, $sales);

        self::assertContainsEquals(ShopSetupIssue::vatNumbersUnchecked(), $issues(new Sales(Buyers::ConsumersAndBusinesses, SalesRegion::Abroad, $kinds)));
        self::assertNotContainsEquals(ShopSetupIssue::vatNumbersUnchecked(), $issues(new Sales(Buyers::ConsumersAndBusinesses, SalesRegion::HomeCountry, $kinds)));
        self::assertNotContainsEquals(ShopSetupIssue::vatNumbersUnchecked(), $issues(new Sales(Buyers::Consumers, SalesRegion::Abroad, $kinds)));
        self::assertNotContainsEquals(ShopSetupIssue::vatNumbersUnchecked(), $issues(new Sales(Buyers::ConsumersAndBusinesses, SalesRegion::Abroad)), 'A ticket never depends on the VAT number.');

        $settings->changeVatNumberCheck(true);
        self::assertNotContainsEquals(ShopSetupIssue::vatNumbersUnchecked(), $issues(new Sales(Buyers::ConsumersAndBusinesses, SalesRegion::Abroad, $kinds)));
    }

    public function testTheEuThresholdIsAskedForAFormSellingDigitalOrSentProductsAbroad(): void
    {
        $settings = $this->complete();
        $issues = fn (Sales $sales): array => $this->check([], $settings)->issues(new PaymentSettings(), $sales);

        self::assertContainsEquals(ShopSetupIssue::euThresholdUnanswered(), $issues(new Sales(Buyers::Consumers, SalesRegion::Abroad, [SupplyKind::Admission, SupplyKind::Digital])));
        self::assertNotContainsEquals(ShopSetupIssue::euThresholdUnanswered(), $issues(new Sales(Buyers::Consumers, SalesRegion::Abroad)), 'Tickets abroad do not follow the threshold.');
        self::assertNotContainsEquals(ShopSetupIssue::euThresholdUnanswered(), $issues(new Sales(Buyers::Consumers, SalesRegion::HomeCountry, [SupplyKind::Admission, SupplyKind::Digital])));

        $settings->changeEuThreshold(false);
        self::assertNotContainsEquals(ShopSetupIssue::euThresholdUnanswered(), $issues(new Sales(Buyers::Consumers, SalesRegion::Abroad, [SupplyKind::Admission, SupplyKind::Digital])));
    }

    /**
     * @param list<TaxRateEntry> $entries
     */
    private function check(array $entries, ShopSettings $settings, bool $invoices = true): ShopSetupCheck
    {
        return new ShopSetupCheck(
            new readonly class($settings) implements ShopSettingsRepositoryInterface {
                public function __construct(
                    private ShopSettings $settings,
                ) {
                }

                public function find(): ShopSettings
                {
                    return $this->settings;
                }

                public function add(ShopSettings $settings): void
                {
                }
            },
            new TaxRates(new InMemoryTaxRateEntries($entries), self::BUNDLED),
            new MockClock(self::TODAY),
            $invoices,
        );
    }

    private function complete(): ShopSettings
    {
        $settings = new ShopSettings();
        $settings->changeAddress('Yiggle B.V.', 'Damrak 1', '1012 LG', 'Amsterdam');
        $settings->changeIban(Iban::tryFrom('NL91ABNA0417164300'));
        $settings->changeInvoiceEmail('invoices@example.org');
        $settings->changeCountry(TaxJurisdiction::country('NL'), 'NL123456789B01');

        return $settings;
    }
}
