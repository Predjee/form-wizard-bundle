<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Commerce\Infrastructure\Tedb;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Yiggle\Hive\Commerce\Application\Tax\Official\OfficialTaxRate;
use Yiggle\Hive\Commerce\Application\Tax\Official\OfficialTaxRatesUnavailable;
use Yiggle\Hive\Commerce\Infrastructure\Tedb\TedbTaxRateSource;

/**
 * The fixture is cut from a real answer of the Taxes in Europe Database (2026-12-09), with product codes removed.
 */
final class TedbTaxRateSourceTest extends TestCase
{
    private const string FIXTURE = __DIR__ . '/../../../../Fixtures/Tedb/retrieve-vat-rates.xml';

    public function testReadsStandardAndReducedRatesOfTheAskedCountryOnly(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['body']];

            return new MockResponse((string) file_get_contents(self::FIXTURE));
        });

        $rates = new TedbTaxRateSource($client)->rates(['BE'], new \DateTimeImmutable('2026-12-09'), new \DateTimeImmutable('2027-12-09'));

        self::assertSame([
            ['BE', 'reduced', 600, '2026-07-01', 'FOODSTUFFS'],
            ['BE', 'reduced', 1200, '2026-07-01', 'RESTAURANT'],
            ['BE', 'standard', 2100, '2026-07-01', null],
        ], self::rows($rates));
        self::assertCount(1, $requests);
        self::assertSame(['POST', 'https://ec.europa.eu/taxation_customs/tedb/ws/'], [$requests[0][0], $requests[0][1]]);
        self::assertStringContainsString('<t:memberStates><t:isoCode>BE</t:isoCode></t:memberStates><t:from>2026-12-09</t:from><t:to>2027-12-09</t:to>', $requests[0][2]);
    }

    public function testEveryCountryIsAskedOnItsOwn(): void
    {
        $client = new MockHttpClient([
            new MockResponse((string) file_get_contents(self::FIXTURE)),
            new MockResponse((string) file_get_contents(self::FIXTURE)),
        ]);

        $rates = new TedbTaxRateSource($client)->rates(['BE', 'NL'], new \DateTimeImmutable('2026-12-09'), new \DateTimeImmutable('2027-12-09'));

        self::assertSame(['BE', 'NL'], array_values(array_unique(array_map(static fn (OfficialTaxRate $rate): string => $rate->country, $rates))));
        self::assertSame(2, $client->getRequestsCount());
    }

    #[DataProvider('failures')]
    public function testAnUnusableAnswerIsUnavailableNeverARate(MockResponse $response): void
    {
        $this->expectException(OfficialTaxRatesUnavailable::class);

        new TedbTaxRateSource(new MockHttpClient($response))->rates(['BE'], new \DateTimeImmutable('2026-12-09'), new \DateTimeImmutable('2027-12-09'));
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function failures(): iterable
    {
        yield 'server error' => [new MockResponse('', [
            'http_code' => 500,
        ])];
        yield 'not xml' => [new MockResponse('<html><body>Maintenance</body></html')];
        yield 'soap fault' => [new MockResponse('<env:Envelope xmlns:env="http://schemas.xmlsoap.org/soap/envelope/"><env:Body><env:Fault><faultcode>env:Client</faultcode><faultstring>TEDB-ERR-2</faultstring></env:Fault></env:Body></env:Envelope>')];
        yield 'unreachable' => [new MockResponse('', [
            'error' => 'Could not resolve host',
        ])];
    }

    public function testAnEntityInTheAnswerIsNotExpanded(): void
    {
        $xml = '<?xml version="1.0"?><!DOCTYPE r [<!ENTITY x SYSTEM "file:///etc/passwd">]><r>&x;</r>';

        $this->expectException(OfficialTaxRatesUnavailable::class);

        TedbTaxRateSource::parse($xml, 'BE');
    }

    /**
     * @param list<OfficialTaxRate> $rates
     *
     * @return list<array{string, string, int, string, string|null}>
     */
    private static function rows(array $rates): array
    {
        $rows = array_map(static fn (OfficialTaxRate $rate): array => [$rate->country, $rate->type->value, $rate->rateBasisPoints, $rate->since->format('Y-m-d'), $rate->category], $rates);
        sort($rows);

        return $rows;
    }
}
