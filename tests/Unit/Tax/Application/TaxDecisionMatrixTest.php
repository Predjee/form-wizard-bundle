<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Tax\Application;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Application\OptionSource\OptionSourceRegistry;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Ordering\Application\OrderLine\OrderLineSourceRegistry;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Pricing\Application\FieldType\FieldPriceRegistry;
use Yiggle\Hive\Pricing\Application\PriceCalculator;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Tax\Application\FormSales;
use Yiggle\Hive\Tax\Application\Regime\EuVat\EuVatQuestion;
use Yiggle\Hive\Tax\Application\Regime\EuVat\EuVatRegime;
use Yiggle\Hive\Tax\Application\Regime\EuVat\EuVatRules;
use Yiggle\Hive\Tax\Application\Regime\EuVat\VatNumberVerifier;
use Yiggle\Hive\Tax\Application\Regime\TaxLine;
use Yiggle\Hive\Tax\Application\Regime\TaxQuoter;
use Yiggle\Hive\Tax\Application\Regime\TaxRegimeRegistry;
use Yiggle\Hive\Tax\Application\TaxRates;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;
use Yiggle\Hive\Tax\Domain\Model\TaxRateEntry;
use Yiggle\Hive\Tests\Support\Ordering\InMemoryShopSettings;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Tax\FakeVatNumberRegistry;
use Yiggle\Hive\Tests\Support\Tax\FixedSellerTaxProfile;
use Yiggle\Hive\Tests\Support\Tax\InMemoryTaxRateEntries;

/**
 * Runs `tests/Fixtures/tax-decisions.json` against the EU VAT regime: country × business × VAT number × category →
 * scheme and rate, on the bundled rates plus the administrator entries the fixture lists; a seller who charges no VAT
 * is decided before any regime. The profile cases start one step
 * earlier, from the Payment tab answers and the answers to the role fields, through the price calculator, with a
 * faked EU VAT register when the case sets `vies`.
 *
 * @phpstan-type TaxCase array{case: string, seller: string, sellerChargesVat: bool, customer: ?string, business: bool, validVatNumber: bool, supplyKind: string, sellerAboveEuThreshold: bool, sellerRegisteredOutsideEu?: list<string>, category: string, date: string, expect: array{scheme: string, ratePpm: int, jurisdiction: string}}
 * @phpstan-type ProfileCase array{case: string, buyers: string, salesRegion: string, supplyKind: string, sellerAboveEuThreshold: bool, sellerRegisteredOutsideEu?: list<string>, vies?: 'registered'|'not_registered'|'down', answers: array{country: ?string, companyName: ?string, taxId: ?string}, category: string, date: string, expect: array{scheme: string, ratePpm: int, jurisdiction: string}}
 * @phpstan-type Matrix array{administratorRates: list<array{country: string, category: string, ratePpm: int, validFrom: string}>, cases: list<TaxCase>, profileCases: list<ProfileCase>}
 */
final class TaxDecisionMatrixTest extends TestCase
{
    private const string FIXTURE = __DIR__ . '/../../../Fixtures/tax-decisions.json';

    /**
     * @return iterable<string, array{TaxCase}>
     */
    public static function cases(): iterable
    {
        foreach (self::matrix()['cases'] as $case) {
            yield $case['case'] => [$case];
        }
    }

    /**
     * @param TaxCase $case
     */
    #[DataProvider('cases')]
    public function testDecision(array $case): void
    {
        $date = new \DateTimeImmutable($case['date'] . ' 14:30');
        $decision = $case['sellerChargesVat'] ? self::rules()->decide(new EuVatQuestion(
            category: TaxCategory::from($case['category']),
            sellerCountry: $case['seller'],
            date: $date,
            customerCountry: $case['customer'],
            business: $case['business'],
            validVatNumber: $case['validVatNumber'],
            supplyKind: SupplyKind::from($case['supplyKind']),
            sellerAboveEuThreshold: $case['sellerAboveEuThreshold'],
            sellerRegisteredOutsideEu: $case['sellerRegisteredOutsideEu'] ?? [],
        )) : new TaxQuoter(self::regimes(), new FixedSellerTaxProfile($case['seller'], false), new MockClock($date))
            ->quote(new CustomerTaxProfile($case['customer'], $case['business']), [
                new TaxLine('line', TaxCategory::from($case['category']), SupplyKind::from($case['supplyKind']), 10000, true),
            ])->decisionFor('line');

        self::assertSame(
            $case['expect'],
            [
                'scheme' => $decision->scheme->value,
                'ratePpm' => $decision->ratePpm,
                'jurisdiction' => $decision->jurisdiction->code(),
            ],
        );
        self::assertSame($case['category'], $decision->category->value);
    }

    /**
     * @return iterable<string, array{ProfileCase}>
     */
    public static function profileCases(): iterable
    {
        foreach (self::matrix()['profileCases'] as $case) {
            yield $case['case'] => [$case];
        }
    }

    /**
     * @param ProfileCase $case
     */
    #[DataProvider('profileCases')]
    public function testDecisionFromTheCustomerProfile(array $case): void
    {
        $form = new Form('form');
        $step = new Step('step');
        $form->addStep($step);
        $ticket = self::field($step, 'ticket', 'text', [
            'taxCategory' => $case['category'],
            SupplyKind::CONFIG_KEY => $case['supplyKind'],
            'pricesExcludeTax' => true,
        ]);
        $ticket->chargeBasePrice('100.00');
        $data = [
            'ticket' => '',
        ];
        foreach ([
            'country' => [CoreFieldType::COUNTRY, FieldRole::BillingCountry],
            'companyName' => ['text', FieldRole::CompanyName],
            'taxId' => ['text', FieldRole::TaxId],
        ] as $name => [$type, $role]) {
            self::field($step, $name, $type, [
                'role' => $role->value,
            ]);
            $data[$name] = $case['answers'][$name];
        }
        $settings = new PaymentSettings()->withOwnCustomers(Buyers::from($case['buyers']), SalesRegion::from($case['salesRegion']));
        $seller = new FixedSellerTaxProfile('NL', registeredIn: $case['sellerRegisteredOutsideEu'] ?? []);
        $shop = InMemoryShopSettings::aboveEuThreshold($case['sellerAboveEuThreshold']);
        $vies = $case['vies'] ?? null;
        $verifier = null;
        if ($vies !== null) {
            $shop->find()?->changeVatNumberCheck(true);
            $registry = new FakeVatNumberRegistry($vies === 'registered' && $case['answers']['taxId'] !== null ? [$case['answers']['taxId']] : []);
            $registry->down = $vies === 'down';
            $verifier = new VatNumberVerifier($shop, $registry);
        }
        $paymentSettings = InMemoryFormPaymentSettings::with($form, $settings);
        $calculator = new PriceCalculator(
            new FieldPriceRegistry(new ServiceLocator([])),
            new ConditionEvaluator(),
            paymentSettings: $paymentSettings,
            taxes: new TaxQuoter(self::regimes($shop, $verifier), $seller, new MockClock($case['date'] . ' 14:30')),
            sales: new FormSales($paymentSettings, $shop, new OptionSourceRegistry(), new OrderLineSourceRegistry()),
        );

        $lines = $calculator->getReceipt($form, [
            'step' => $data,
        ])->getLines();

        self::assertCount(1, $lines);
        $decision = $lines[0]->vatParts[0]->tax;
        self::assertSame(
            $case['expect'],
            [
                'scheme' => $decision->scheme->value,
                'ratePpm' => $decision->ratePpm,
                'jurisdiction' => $decision->jurisdiction->code(),
            ],
        );
    }

    public function testUnknownCountryFallsBackWithAWarning(): void
    {
        $logger = self::logger();
        $decision = new EuVatRules(new TaxRates(), $logger)->decide(new EuVatQuestion(TaxCategory::Standard, 'NL', new \DateTimeImmutable('2026-12-04'), customerCountry: 'Nederland'));

        self::assertSame([210000, 'NL'], [$decision->ratePpm, $decision->jurisdiction->code()]);
        self::assertSame(['warning'], $logger->levels);
    }

    public function testMissingDestinationRateFallsBackWithAWarning(): void
    {
        $logger = self::logger();
        $decision = new EuVatRules(new TaxRates(), $logger)->decide(new EuVatQuestion(TaxCategory::SecondReduced, 'BE', new \DateTimeImmutable('2026-12-04'), customerCountry: 'DE', supplyKind: SupplyKind::GoodsSent, sellerAboveEuThreshold: true));

        self::assertSame([60000, 'BE'], [$decision->ratePpm, $decision->jurisdiction->code()]);
        self::assertSame(['warning'], $logger->levels);
    }

    public function testMissingRateWhereTheSellerIsRegisteredChargesNoneWithAnError(): void
    {
        $logger = self::logger();
        $decision = new EuVatRules(new TaxRates(), $logger)->decide(new EuVatQuestion(TaxCategory::Standard, 'NL', new \DateTimeImmutable('2026-12-04'), customerCountry: 'US', supplyKind: SupplyKind::Digital, sellerRegisteredOutsideEu: ['US']));

        self::assertSame([0, 'US', TaxScheme::ZeroRated], [$decision->ratePpm, $decision->jurisdiction->code(), $decision->scheme]);
        self::assertSame(['error'], $logger->levels);
    }

    public function testBundledDataCoversEveryMemberStateFromBeforeTracking(): void
    {
        $rates = new TaxRates();
        foreach (['AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK'] as $country) {
            self::assertNotNull($rates->rateFor($country, TaxCategory::Standard, new \DateTimeImmutable('2000-01-01')), $country);
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function field(Step $step, string $name, string $type, array $config): StepField
    {
        $field = new Field($name);
        $field->rename($name);
        $field->changeType($type);
        $field->configure($config);
        $stepField = new StepField($step, $field);
        $step->addStepField($stepField);

        return $stepField;
    }

    private static function regimes(?InMemoryShopSettings $shop = null, ?VatNumberVerifier $verifier = null): TaxRegimeRegistry
    {
        return new TaxRegimeRegistry([new EuVatRegime(self::rules(), $shop, $verifier)]);
    }

    private static function rules(): EuVatRules
    {
        $entries = array_map(
            static fn (array $rate): TaxRateEntry => new TaxRateEntry($rate['country'], TaxCategory::from($rate['category']), $rate['ratePpm'], new \DateTimeImmutable($rate['validFrom'])),
            self::matrix()['administratorRates'],
        );

        return new EuVatRules(new TaxRates(new InMemoryTaxRateEntries($entries)));
    }

    /**
     * @return Matrix
     */
    private static function matrix(): array
    {
        /** @var Matrix */
        return json_decode((string) file_get_contents(self::FIXTURE), true, flags: \JSON_THROW_ON_ERROR);
    }

    private static function logger(): RecordingLogger
    {
        return new RecordingLogger();
    }
}

/**
 * @internal
 */
final class RecordingLogger extends AbstractLogger
{
    /**
     * @var list<string>
     */
    public array $levels = [];

    #[\Override]
    public function log($level, \Stringable|string $message, array $context = []): void
    {
        $this->levels[] = \is_string($level) ? $level : 'unknown';
    }
}
