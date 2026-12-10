<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Commerce\Application\Tax;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\Hive\Commerce\Application\Pricing\PriceCalculator;
use Yiggle\Hive\Commerce\Application\Tax\CustomerTaxProfileReader;
use Yiggle\Hive\Commerce\Application\Tax\TaxQuestion;
use Yiggle\Hive\Commerce\Application\Tax\TaxRateResolver;
use Yiggle\Hive\Commerce\Application\Tax\TaxRates;
use Yiggle\Hive\Commerce\Application\Tax\VatNumberVerifier;
use Yiggle\Hive\Commerce\Domain\Model\Buyers;
use Yiggle\Hive\Commerce\Domain\Model\PaymentSettings;
use Yiggle\Hive\Commerce\Domain\Model\SalesRegion;
use Yiggle\Hive\Commerce\Domain\Model\TaxRateEntry;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Application\FieldType\WizardFieldTypeRegistry;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Tests\Support\Commerce\FakeVatNumberRegistry;
use Yiggle\Hive\Tests\Support\Commerce\FixedSellerTaxProfile;
use Yiggle\Hive\Tests\Support\Commerce\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Commerce\InMemoryShopSettings;
use Yiggle\Hive\Tests\Support\Commerce\InMemoryTaxRateEntries;

/**
 * Runs `tests/Fixtures/tax-decisions.json`: country × business × VAT number × category → scheme and rate,
 * on the bundled rates plus the administrator entries the fixture lists. The profile cases start one step
 * earlier, from the Payment tab answers and the answers to the role fields, through the price calculator, with a
 * faked EU VAT register when the case sets `vies`.
 *
 * @phpstan-type TaxCase array{case: string, seller: string, sellerChargesVat: bool, customer: ?string, business: bool, validVatNumber: bool, supplyKind: string, sellerAboveEuThreshold: bool, sellerRegisteredOutsideEu?: list<string>, category: string, date: string, expect: array{scheme: string, ratePpm: int, jurisdiction: string}}
 * @phpstan-type ProfileCase array{case: string, buyers: string, salesRegion: string, supplyKind: string, sellerAboveEuThreshold: bool, sellerRegisteredOutsideEu?: list<string>, vies?: 'registered'|'not_registered'|'down', answers: array{country: ?string, companyName: ?string, vatNumber: ?string}, category: string, date: string, expect: array{scheme: string, ratePpm: int, jurisdiction: string}}
 * @phpstan-type Matrix array{administratorRates: list<array{country: string, category: string, rate: int, validFrom: string}>, cases: list<TaxCase>, profileCases: list<ProfileCase>}
 */
final class TaxDecisionMatrixTest extends TestCase
{
    private const string FIXTURE = __DIR__ . '/../../../../Fixtures/tax-decisions.json';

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
        $decision = self::resolver()->decide(new TaxQuestion(
            category: TaxCategory::from($case['category']),
            sellerCountry: $case['seller'],
            date: new \DateTimeImmutable($case['date'] . ' 14:30'),
            sellerChargesVat: $case['sellerChargesVat'],
            customerCountry: $case['customer'],
            business: $case['business'],
            validVatNumber: $case['validVatNumber'],
            supplyKind: SupplyKind::from($case['supplyKind']),
            sellerAboveEuThreshold: $case['sellerAboveEuThreshold'],
            sellerRegisteredOutsideEu: $case['sellerRegisteredOutsideEu'] ?? [],
        ));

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
        $form = new WizardForm('form');
        $step = new WizardStep('step');
        $form->addStep($step);
        $ticket = self::field($step, 'ticket', 'text', [
            'vatRate' => $case['category'],
            'pricesExcludeVat' => true,
        ]);
        $ticket->setBasePrice('100.00');
        $data = [
            'ticket' => '',
        ];
        foreach ([
            'country' => [CoreFieldType::COUNTRY, FieldRole::BillingCountry],
            'companyName' => ['text', FieldRole::CompanyName],
            'vatNumber' => ['text', FieldRole::VatNumber],
        ] as $name => [$type, $role]) {
            self::field($step, $name, $type, [
                'role' => $role->value,
            ]);
            $data[$name] = $case['answers'][$name];
        }
        $settings = new PaymentSettings()
            ->withBuyers(Buyers::from($case['buyers']))
            ->withSalesRegion(SalesRegion::from($case['salesRegion']))
            ->withSupplyKind(SupplyKind::from($case['supplyKind']));
        $seller = new FixedSellerTaxProfile('NL', aboveEuThreshold: $case['sellerAboveEuThreshold'], registeredOutsideEu: $case['sellerRegisteredOutsideEu'] ?? []);
        $calculator = new PriceCalculator(
            new WizardFieldTypeRegistry(new ServiceLocator([])),
            new ConditionEvaluator(),
            paymentSettings: InMemoryFormPaymentSettings::with($form, $settings),
            taxRates: self::resolver(),
            seller: $seller,
            clock: new MockClock($case['date'] . ' 14:30'),
            customers: self::customers($case['vies'] ?? null, $case['answers']['vatNumber'], $seller),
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
        $decision = new TaxRateResolver(new TaxRates(), $logger)->decide(new TaxQuestion(TaxCategory::Standard, 'NL', new \DateTimeImmutable('2026-12-04'), customerCountry: 'Nederland'));

        self::assertSame([210000, 'NL'], [$decision->ratePpm, $decision->jurisdiction->code()]);
        self::assertSame(['warning'], $logger->levels);
    }

    public function testMissingDestinationRateFallsBackWithAWarning(): void
    {
        $logger = self::logger();
        $decision = new TaxRateResolver(new TaxRates(), $logger)->decide(new TaxQuestion(TaxCategory::SecondReduced, 'BE', new \DateTimeImmutable('2026-12-04'), customerCountry: 'DE', supplyKind: SupplyKind::GoodsSent, sellerAboveEuThreshold: true));

        self::assertSame([60000, 'BE'], [$decision->ratePpm, $decision->jurisdiction->code()]);
        self::assertSame(['warning'], $logger->levels);
    }

    public function testMissingRateWhereTheSellerIsRegisteredChargesNoneWithAnError(): void
    {
        $logger = self::logger();
        $decision = new TaxRateResolver(new TaxRates(), $logger)->decide(new TaxQuestion(TaxCategory::Standard, 'NL', new \DateTimeImmutable('2026-12-04'), customerCountry: 'US', supplyKind: SupplyKind::Digital, sellerRegisteredOutsideEu: ['US']));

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
    private static function field(WizardStep $step, string $name, string $type, array $config): WizardStepField
    {
        $field = new WizardField($name);
        $field->setName($name);
        $field->setType($type);
        $field->setConfig($config);
        $stepField = new WizardStepField($step, $field);
        $step->addStepField($stepField);

        return $stepField;
    }

    private static function customers(?string $vies, ?string $vatNumber, FixedSellerTaxProfile $seller): CustomerTaxProfileReader
    {
        if ($vies === null) {
            return new CustomerTaxProfileReader(seller: $seller);
        }
        $registry = new FakeVatNumberRegistry($vies === 'registered' && $vatNumber !== null ? [$vatNumber] : []);
        $registry->down = $vies === 'down';

        return new CustomerTaxProfileReader(new VatNumberVerifier(InMemoryShopSettings::checkingVatNumbers(), $registry), $seller);
    }

    private static function resolver(): TaxRateResolver
    {
        $entries = array_map(
            static fn (array $rate): TaxRateEntry => new TaxRateEntry($rate['country'], TaxCategory::from($rate['category']), $rate['rate'], new \DateTimeImmutable($rate['validFrom'])),
            self::matrix()['administratorRates'],
        );

        return new TaxRateResolver(new TaxRates(new InMemoryTaxRateEntries($entries)));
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
