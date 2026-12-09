<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Tedb;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Yiggle\Hive\Commerce\Application\Tax\Official\OfficialRateType;
use Yiggle\Hive\Commerce\Application\Tax\Official\OfficialTaxRate;
use Yiggle\Hive\Commerce\Application\Tax\Official\OfficialTaxRateSourceInterface;
use Yiggle\Hive\Commerce\Application\Tax\Official\OfficialTaxRatesUnavailable;

/**
 * Reads the rates of the European Commission's Taxes in Europe Database through its SOAP service, posting the
 * envelope with the HTTP client and reading the answer with DOM, so no SOAP extension is needed. Only the standard
 * rate and the reduced and super-reduced rates are read; exemptions and parking rates are not rates a shop charges.
 *
 * @internal
 */
final readonly class TedbTaxRateSource implements OfficialTaxRateSourceInterface
{
    // A fixed host: only member state codes and dates go into the request body.
    private const string URL = 'https://ec.europa.eu/taxation_customs/tedb/ws/';

    private const string ACTION = 'urn:ec.europa.eu:taxud:tedb:services:v1:VatRetrievalService/RetrieveVatRates';

    private const string SERVICE = 'urn:ec.europa.eu:taxud:tedb:services:v1:IVatRetrievalService';

    private const string TYPES = 'urn:ec.europa.eu:taxud:tedb:services:v1:IVatRetrievalService:types';

    private const float TIMEOUT = 5.0;

    public function __construct(
        private HttpClientInterface $httpClient,
    ) {
    }

    #[\Override]
    public function rates(array $countries, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $rates = [];
        foreach ($countries as $country) {
            array_push($rates, ...self::parse($this->ask($country, $from, $to), $country));
        }

        return $rates;
    }

    /**
     * @return list<OfficialTaxRate>
     */
    public static function parse(string $xml, string $country): array
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            // No network access and no entity expansion while reading what a remote service sent.
            $loaded = $xml !== '' && $document->loadXML($xml, \LIBXML_NONET | \LIBXML_NOCDATA);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (! $loaded) {
            throw new OfficialTaxRatesUnavailable(\sprintf('The Taxes in Europe Database answered no XML for %s.', $country));
        }

        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('t', self::TYPES);
        $xpath->registerNamespace('s', self::SERVICE);
        $answer = $xpath->query('//s:retrieveVatRatesRespMsg');
        if ($answer === false || $answer->length !== 1) {
            throw new OfficialTaxRatesUnavailable(\sprintf('The Taxes in Europe Database answered no rates for %s.', $country));
        }

        $rates = [];
        foreach ($xpath->query('//t:vatRateResults') ?: [] as $result) {
            $rate = $result instanceof \DOMElement ? self::rate($xpath, $result) : null;
            if ($rate !== null && $rate->country === $country) {
                $rates[] = $rate;
            }
        }

        return $rates;
    }

    private function ask(string $country, \DateTimeImmutable $from, \DateTimeImmutable $to): string
    {
        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            throw new OfficialTaxRatesUnavailable(\sprintf('"%s" is not a member state code.', $country));
        }

        try {
            $response = $this->httpClient->request('POST', self::URL, [
                'headers' => [
                    'Content-Type' => 'text/xml; charset=utf-8',
                    'SOAPAction' => '"' . self::ACTION . '"',
                ],
                'body' => self::envelope($country, $from, $to),
                'timeout' => self::TIMEOUT,
                'max_duration' => self::TIMEOUT * 3,
            ]);
            $status = $response->getStatusCode();
            $body = $response->getContent(false);
        } catch (ExceptionInterface $exception) {
            throw new OfficialTaxRatesUnavailable(\sprintf('The Taxes in Europe Database could not be reached for %s.', $country), previous: $exception);
        }
        if ($status !== 200) {
            throw new OfficialTaxRatesUnavailable(\sprintf('The Taxes in Europe Database answered HTTP %d for %s.', $status, $country));
        }

        return $body;
    }

    private static function envelope(string $country, \DateTimeImmutable $from, \DateTimeImmutable $to): string
    {
        return \sprintf(
            '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:s="%s" xmlns:t="%s"><soapenv:Header/><soapenv:Body><s:retrieveVatRatesReqMsg><t:memberStates><t:isoCode>%s</t:isoCode></t:memberStates><t:from>%s</t:from><t:to>%s</t:to></s:retrieveVatRatesReqMsg></soapenv:Body></soapenv:Envelope>',
            self::SERVICE,
            self::TYPES,
            $country,
            $from->format('Y-m-d'),
            $to->format('Y-m-d'),
        );
    }

    private static function rate(\DOMXPath $xpath, \DOMElement $result): ?OfficialTaxRate
    {
        $text = static fn (string $path): string => trim((string) $xpath->evaluate('string(' . $path . ')', $result));
        $type = match ([$text('t:type'), $text('t:rate/t:type')]) {
            ['STANDARD', 'DEFAULT'] => OfficialRateType::Standard,
            ['REDUCED', 'REDUCED_RATE'], ['REDUCED', 'SUPER_REDUCED_RATE'] => OfficialRateType::Reduced,
            default => null,
        };
        $basisPoints = self::basisPoints($text('t:rate/t:value'));
        $since = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($text('t:situationOn'), 0, 10));
        if ($type === null || $basisPoints === null || $since === false) {
            return null;
        }
        $category = $text('t:category/t:identifier');

        return new OfficialTaxRate($text('t:memberState'), $type, $basisPoints, $since, $category === '' ? null : $category);
    }

    /**
     * "21.0" or "5.5" as basis points, without floating point.
     */
    private static function basisPoints(string $value): ?int
    {
        if (preg_match('/^(\d{1,3})(?:\.(\d{1,2})\d*)?$/', $value, $match) !== 1) {
            return null;
        }
        $basisPoints = (int) $match[1] * 100 + (int) str_pad($match[2] ?? '', 2, '0');

        return $basisPoints <= 10000 ? $basisPoints : null;
    }
}
