<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Infrastructure\Vies;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\VatNumberRegistration;
use Yiggle\FormWizardBundle\Commerce\Domain\Shop\VatNumber;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Vies\ViesVatNumberRegistry;
use Yiggle\FormWizardBundle\Submission\Application\Security\AttemptLimiter;

final class ViesVatNumberRegistryTest extends TestCase
{
    /**
     * @var list<array{string, string, array<string, mixed>}>
     */
    private array $requests = [];

    public function testAsksTheFixedHostWithTheNumberInTheBodyAndCachesTheAnswer(): void
    {
        $registry = $this->registry([new JsonMockResponse([
            'valid' => true,
        ])]);

        self::assertSame(VatNumberRegistration::Registered, $registry->lookup(self::number()));
        self::assertSame(VatNumberRegistration::Registered, $registry->lookup(self::number()));

        self::assertCount(1, $this->requests);
        [$method, $url, $options] = $this->requests[0];
        self::assertSame(['POST', 'https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number'], [$method, $url]);
        self::assertSame('{"countryCode":"BE","vatNumber":"0123456789"}', $options['body']);
        self::assertSame(5.0, $options['timeout']);
    }

    public function testAnInvalidNumberIsNotRegistered(): void
    {
        $registry = $this->registry([new JsonMockResponse([
            'valid' => false,
            'userError' => 'INVALID',
        ])]);

        self::assertSame(VatNumberRegistration::NotRegistered, $registry->lookup(self::number()));
    }

    public function testAMemberStateThatCannotAnswerIsUnknown(): void
    {
        $registry = $this->registry([new JsonMockResponse([
            'valid' => false,
            'userError' => 'MS_UNAVAILABLE',
        ])]);

        self::assertSame(VatNumberRegistration::Unknown, $registry->lookup(self::number()));
    }

    public function testARegisterThatIsDownIsUnknown(): void
    {
        $registry = $this->registry([new MockResponse('', [
            'http_code' => 503,
        ]), new MockResponse('', [
            'error' => 'timeout',
        ])]);

        self::assertSame(VatNumberRegistration::Unknown, $registry->lookup(self::number()));
        self::assertSame(VatNumberRegistration::Unknown, $registry->lookup(VatNumber::fromPrefixed('NL123456789B01') ?? self::fail()));
    }

    public function testAVisitorWhoChecksTooManyNumbersGetsNoMoreRequests(): void
    {
        $registry = $this->registry([
            new JsonMockResponse([
                'valid' => true,
            ]),
            new JsonMockResponse([
                'valid' => true,
            ]),
        ], maxChecks: 1);

        self::assertSame(VatNumberRegistration::Registered, $registry->lookup(self::number()));
        self::assertSame(VatNumberRegistration::Unknown, $registry->lookup(VatNumber::fromPrefixed('NL123456789B01') ?? self::fail()));
        self::assertSame(VatNumberRegistration::Registered, $registry->lookup(self::number()), 'A cached answer costs no attempt.');
        self::assertCount(1, $this->requests);
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function registry(array $responses, int $maxChecks = 10): ViesVatNumberRegistry
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->requests[] = [$method, $url, $options];

            return array_shift($responses) ?? self::fail('No more responses.');
        });
        $requests = new RequestStack();
        $requests->push(Request::create('/', server: [
            'REMOTE_ADDR' => '203.0.113.7',
        ]));

        return new ViesVatNumberRegistry(
            $client,
            new ArrayAdapter(),
            new AttemptLimiter(new ArrayAdapter(), new LockFactory(new InMemoryStore())),
            $requests,
            $maxChecks,
        );
    }

    private static function number(): VatNumber
    {
        return VatNumber::fromPrefixed('BE0123456789') ?? self::fail();
    }
}
