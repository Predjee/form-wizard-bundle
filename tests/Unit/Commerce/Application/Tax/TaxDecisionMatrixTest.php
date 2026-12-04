<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Tax;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\TaxQuestion;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\TaxRateResolver;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\TaxRates;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\TaxRateEntry;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\TaxRateEntryRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;

/**
 * Runs `tests/Fixtures/tax-decisions.json` (FW-984): country × business × VAT number × category → scheme and rate,
 * on the bundled rates plus the administrator entries the fixture lists.
 *
 * @phpstan-type TaxCase array{case: string, seller: string, sellerChargesVat: bool, customer: ?string, business: bool, validVatNumber: bool, category: string, date: string, expect: array{scheme: string, rate: int, country: string}}
 * @phpstan-type Matrix array{administratorRates: list<array{country: string, category: string, rate: int, validFrom: string}>, cases: list<TaxCase>}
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
        ));

        self::assertSame(
            $case['expect'],
            [
                'scheme' => $decision->scheme->value,
                'rate' => $decision->rateBasisPoints,
                'country' => $decision->country,
            ],
        );
        self::assertSame($case['category'], $decision->category->value);
    }

    public function testUnknownCountryFallsBackWithAWarning(): void
    {
        $logger = self::logger();
        $decision = new TaxRateResolver(new TaxRates(), $logger)->decide(new TaxQuestion(TaxCategory::Standard, 'NL', new \DateTimeImmutable('2026-12-04'), customerCountry: 'Nederland'));

        self::assertSame([2100, 'NL'], [$decision->rateBasisPoints, $decision->country]);
        self::assertSame(['warning'], $logger->levels);
    }

    public function testMissingDestinationRateFallsBackWithAWarning(): void
    {
        $logger = self::logger();
        $decision = new TaxRateResolver(new TaxRates(), $logger)->decide(new TaxQuestion(TaxCategory::SecondReduced, 'BE', new \DateTimeImmutable('2026-12-04'), customerCountry: 'DE'));

        self::assertSame([600, 'BE'], [$decision->rateBasisPoints, $decision->country]);
        self::assertSame(['warning'], $logger->levels);
    }

    public function testBundledDataCoversEveryMemberStateFromBeforeTracking(): void
    {
        $rates = new TaxRates();
        foreach (['AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK'] as $country) {
            self::assertNotNull($rates->rateFor($country, TaxCategory::Standard, new \DateTimeImmutable('2000-01-01')), $country);
        }
    }

    private static function resolver(): TaxRateResolver
    {
        $entries = array_map(
            static fn (array $rate): TaxRateEntry => new TaxRateEntry($rate['country'], TaxCategory::from($rate['category']), $rate['rate'], new \DateTimeImmutable($rate['validFrom'])),
            self::matrix()['administratorRates'],
        );

        return new TaxRateResolver(new TaxRates(new readonly class($entries) implements TaxRateEntryRepositoryInterface {
            /**
             * @param list<TaxRateEntry> $entries
             */
            public function __construct(
                private array $entries,
            ) {
            }

            public function add(TaxRateEntry $entry): void
            {
                throw new \LogicException('Not used.');
            }

            public function findAll(): array
            {
                return $this->entries;
            }
        }));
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
