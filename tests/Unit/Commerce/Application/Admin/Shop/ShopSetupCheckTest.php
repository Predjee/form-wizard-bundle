<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Commerce\Application\Admin\Shop;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Yiggle\Hive\Commerce\Application\Admin\Shop\SellerTaxRateSchedule;
use Yiggle\Hive\Commerce\Application\Admin\Shop\ShopSetupCheck;
use Yiggle\Hive\Commerce\Application\Admin\Shop\ShopSetupIssue;
use Yiggle\Hive\Commerce\Application\Tax\TaxRates;
use Yiggle\Hive\Commerce\Domain\Model\Buyers;
use Yiggle\Hive\Commerce\Domain\Model\InvoiceMode;
use Yiggle\Hive\Commerce\Domain\Model\PaymentMode;
use Yiggle\Hive\Commerce\Domain\Model\PaymentSettings;
use Yiggle\Hive\Commerce\Domain\Model\SalesRegion;
use Yiggle\Hive\Commerce\Domain\Model\ShopSettings;
use Yiggle\Hive\Commerce\Domain\Model\TaxRateEntry;
use Yiggle\Hive\Commerce\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Shop\Iban;
use Yiggle\Hive\Commerce\Domain\Shop\VatNumber;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Tests\Support\Commerce\InMemoryTaxRateEntries;

/**
 * The shop setup check and the rates screen read the same schedule (ADR 021): bundled rates plus the administrator's.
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

    public function testMissingDetailsAreNamed(): void
    {
        $issues = $this->check([], new ShopSettings())->issues();

        self::assertSame(ShopSetupIssue::MISSING_DETAILS, $issues[0]->type);
        self::assertSame(['companyName', 'address', 'postalCode', 'city', 'iban', 'invoiceEmail', 'vatNumber'], $issues[0]->settings);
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
        $form = new PaymentSettings()->withBuyers(Buyers::ConsumersAndBusinesses)->withSalesRegion(SalesRegion::EuropeanUnion)->withSupplyKind(SupplyKind::Service);

        self::assertSame([], $this->check([], $this->complete())->issues($form, []));
    }

    public function testOnlyTheKindsOfVatAFormUsesAnnounceRateChanges(): void
    {
        $issues = $this->check([new TaxRateEntry('NL', TaxCategory::Reduced, 800, new \DateTimeImmutable('2027-01-01'))], $this->complete())->issues(null, [TaxCategory::Reduced]);

        self::assertEquals([ShopSetupIssue::rateOverridden(TaxCategory::Reduced, '8', '9')], $issues);
    }

    public function testAnOwnRateInForceThatDiffersFromTheOfficialOneIsNamed(): void
    {
        $issues = $this->check([new TaxRateEntry('NL', TaxCategory::Reduced, 800, new \DateTimeImmutable('2027-01-01'))], $this->complete())->issues();

        self::assertContainsEquals(ShopSetupIssue::rateOverridden(TaxCategory::Reduced, '8', '9'), $issues);
    }

    public function testAnOwnRateThatReplacesABundledChangeIsNamedInsteadOfTheChange(): void
    {
        $issues = $this->check([new TaxRateEntry('NL', TaxCategory::Standard, 2150, new \DateTimeImmutable('2027-04-01'))], $this->complete())->issues();

        self::assertEquals([ShopSetupIssue::rateChangeOverridden(TaxCategory::Standard, '21.5', '22', new \DateTimeImmutable('2027-04-01'))], $issues);
    }

    public function testAnOwnRateEqualToTheBundledChangeIsNoIssueButTheChangeIsStillAnnounced(): void
    {
        $issues = $this->check([new TaxRateEntry('NL', TaxCategory::Standard, 2200, new \DateTimeImmutable('2027-04-01'))], $this->complete())->issues();

        self::assertEquals([ShopSetupIssue::rateChangeComing(TaxCategory::Standard, '21', '22', new \DateTimeImmutable('2027-04-01'))], $issues);
    }

    public function testASellerWithoutVatHasNoRateIssues(): void
    {
        $settings = $this->complete();
        $settings->changeVatStatus(false);

        self::assertSame([], $this->check([new TaxRateEntry('NL', TaxCategory::Reduced, 800, new \DateTimeImmutable('2027-01-01'))], $settings)->issues());
    }

    public function testTheScreenShowsTheRateInForceAndTheChangesToCome(): void
    {
        $entries = new InMemoryTaxRateEntries([
            new TaxRateEntry('NL', TaxCategory::Standard, 2150, new \DateTimeImmutable('2027-04-01')),
            new TaxRateEntry('NL', TaxCategory::Reduced, 800, new \DateTimeImmutable('2027-01-01')),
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
        $form = new PaymentSettings()->withBuyers(Buyers::ConsumersAndBusinesses)->withSalesRegion(SalesRegion::EuropeanUnion)->withSupplyKind(SupplyKind::Service);

        self::assertContainsEquals(ShopSetupIssue::vatNumbersUnchecked(), $this->check([], $settings)->issues($form));
        self::assertNotContainsEquals(ShopSetupIssue::vatNumbersUnchecked(), $this->check([], $settings)->issues($form->withSalesRegion(SalesRegion::HomeCountry)));
        self::assertNotContainsEquals(ShopSetupIssue::vatNumbersUnchecked(), $this->check([], $settings)->issues($form->withBuyers(Buyers::Consumers)));
        self::assertNotContainsEquals(ShopSetupIssue::vatNumbersUnchecked(), $this->check([], $settings)->issues($form->withSupplyKind(SupplyKind::Admission)));

        $settings->changeVatNumberCheck(true);
        self::assertNotContainsEquals(ShopSetupIssue::vatNumbersUnchecked(), $this->check([], $settings)->issues($form));
    }

    /**
     * @param list<TaxRateEntry> $entries
     */
    private function check(array $entries, ShopSettings $settings): ShopSetupCheck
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
        );
    }

    private function complete(): ShopSettings
    {
        $settings = new ShopSettings();
        $settings->changeAddress('Yiggle B.V.', 'Damrak 1', '1012 LG', 'Amsterdam');
        $settings->changeIban(Iban::tryFrom('NL91ABNA0417164300'));
        $settings->changeInvoiceEmail('invoices@example.org');
        $settings->changeCountry('NL', VatNumber::tryFrom('NL123456789B01', 'NL'));

        return $settings;
    }
}
