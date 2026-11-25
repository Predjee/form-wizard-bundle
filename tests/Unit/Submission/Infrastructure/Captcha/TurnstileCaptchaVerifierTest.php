<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\Infrastructure\Captcha;

use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Captcha\TurnstileCaptchaVerifier;

final class TurnstileCaptchaVerifierTest extends TestCase
{
    public function testSuccessfulVerification(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['body'] ?? ''];

            return new MockResponse('{"success":true}');
        });

        $verifier = new TurnstileCaptchaVerifier($client, 'site-key', 'secret-key');

        self::assertTrue($verifier->verify('token', '10.0.0.1'));
        self::assertCount(1, $requests);
        self::assertSame('POST', $requests[0][0]);
        self::assertSame('https://challenges.cloudflare.com/turnstile/v0/siteverify', $requests[0][1]);
        self::assertIsString($requests[0][2]);
        parse_str($requests[0][2], $body);
        self::assertSame([
            'secret' => 'secret-key',
            'response' => 'token',
            'remoteip' => '10.0.0.1',
        ], $body);
    }

    public function testFailedVerification(): void
    {
        $verifier = new TurnstileCaptchaVerifier(new MockHttpClient(new MockResponse('{"success":false}')), 'site-key', 'secret-key');

        self::assertFalse($verifier->verify('token', null));
    }

    public function testErrorResponseFails(): void
    {
        $verifier = new TurnstileCaptchaVerifier(new MockHttpClient(new MockResponse('{}', [
            'http_code' => 500,
        ])), 'site-key', 'secret-key');

        self::assertFalse($verifier->verify('token', null));
    }

    public function testEmptyOrOversizedTokenFailsWithoutRequest(): void
    {
        $client = new MockHttpClient(static function (): MockResponse {
            self::fail('No request expected.');
        });
        $verifier = new TurnstileCaptchaVerifier($client, 'site-key', 'secret-key');

        self::assertFalse($verifier->verify('', null));
        self::assertFalse($verifier->verify(str_repeat('a', 2049), null));
        self::assertSame(0, $client->getRequestsCount());
    }

    public function testTransportErrorFailsAndIsLogged(): void
    {
        $logger = new class() extends AbstractLogger {
            /**
             * @var list<string>
             */
            public array $levels = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->levels[] = (string) $level;
            }
        };
        $client = new MockHttpClient(static function (): never {
            throw new TransportException('Connection refused');
        });

        $verifier = new TurnstileCaptchaVerifier($client, 'site-key', 'secret-key', $logger);

        self::assertFalse($verifier->verify('token', null));
        self::assertSame(['error'], $logger->levels);
    }

    public function testWidgetSettings(): void
    {
        $verifier = new TurnstileCaptchaVerifier(new MockHttpClient(), 'site-key', 'secret-key');

        self::assertSame('cf-turnstile-response', $verifier->responseField());
        self::assertSame('site-key', $verifier->siteKey());
        self::assertSame('@YiggleFormWizard/submission/wizard/captcha/_turnstile.html.twig', $verifier->widgetTemplate());
    }
}
