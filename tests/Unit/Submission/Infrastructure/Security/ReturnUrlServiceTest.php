<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\Infrastructure\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Security\ReturnUrlService;

final class ReturnUrlServiceTest extends TestCase
{
    #[DataProvider('validUrlProvider')]
    public function testItNormalizesSafeReturnUrls(string $url): void
    {
        self::assertSame($url, $this->createService()->normalize($url));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validUrlProvider(): iterable
    {
        yield 'relative path' => ['/pagina'];
        yield 'relative path with query' => ['/pagina?bron=wizard'];
        yield 'http URL' => ['http://example.com/pagina'];
        yield 'https URL' => ['https://example.com/pagina'];
    }

    #[DataProvider('unsafeUrlProvider')]
    public function testItRejectsUnsafeReturnUrls(string $url): void
    {
        self::assertNull($this->createService()->normalize($url));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeUrlProvider(): iterable
    {
        yield 'empty URL' => [''];
        yield 'protocol-relative URL' => ['//evil.tld/phishing'];
        yield 'javascript URL' => ['javascript:alert(1)'];
        yield 'relative URL without leading slash' => ['pagina'];
        yield 'backslash URL' => ['/\\evil.tld'];
        yield 'control character' => ["/pagina\nLocation: https://evil.tld"];
    }

    public function testItOnlyResolvesAbsoluteUrlsForTheCurrentHost(): void
    {
        $service = $this->createService();

        self::assertNull($service->resolveReturnTo('example.com', 'https://evil.tld/phishing'));
        self::assertSame('https://example.com/pagina', $service->resolveReturnTo('example.com', 'https://example.com/pagina'));
        self::assertSame('/pagina', $service->resolveReturnTo('example.com', '/pagina'));
        self::assertNull($service->resolveReturnTo('example.com', null));
    }

    public function testItSkipsAnExternalStoredUrlForTheNextCandidate(): void
    {
        self::assertSame(
            '/pagina',
            $this->createService()->resolveReturnTo('example.com', 'https://evil.tld/phishing', '/pagina'),
        );
        self::assertSame(
            '/eerst',
            $this->createService()->resolveReturnTo('example.com', '/eerst', '/pagina'),
        );
    }

    public function testSignedReturnUrlCarriesSubmissionReferenceAndRejectsTampering(): void
    {
        $service = $this->createService();
        $url = $service->buildSignedFinalUrl('https://example.test/form?source=checkout', 'submission-123', 'wizard-123');
        self::assertStringContainsString('fw_submission=submission-123', $url);
        self::assertStringNotContainsString('fw_status', $url);
        self::assertTrue($service->isValidSignedReturnUrl($url, 'example.test'));
        $tampered = str_replace('submission-123', 'submission-456', $url);
        self::assertFalse($service->isValidSignedReturnUrl($tampered, 'example.test'));
        self::assertFalse($service->isValidSignedReturnUrl($url, 'other.test'));
    }

    public function testSignedReturnUrlExpiresAfterTwentyFourHours(): void
    {
        $now = new \DateTimeImmutable('2026-10-30T10:00:00+00:00');
        $clock = $this->createStub(\Psr\Clock\ClockInterface::class);
        $clock->method('now')->willReturnCallback(static function () use (&$now): \DateTimeImmutable {
            return $now;
        });
        $service = new ReturnUrlService(new UriSigner('secret', 'fw_sig', clock: $clock));
        $url = $service->buildSignedFinalUrl('https://example.test/form', 'submission', 'wizard');
        self::assertSame($now->getTimestamp() + 86400, Request::create($url)->query->getInt('_expiration'));
        self::assertTrue($service->isValidSignedReturnUrl($url, 'example.test'));
        $now = $now->modify('+23 hours 59 minutes 59 seconds');
        self::assertTrue($service->isValidSignedReturnUrl($url, 'example.test'));
        $now = $now->modify('+2 seconds');
        self::assertFalse($service->isValidSignedReturnUrl($url, 'example.test'));
    }

    public function testLegacySignatureWithoutExpiryIsRejected(): void
    {
        $url = new UriSigner('secret', 'fw_sig')->sign('https://example.test/form?fw_submission=submission&fw_wizard_id=wizard');
        self::assertFalse($this->createService()->isValidSignedReturnUrl($url, 'example.test'));
    }

    private function createService(): ReturnUrlService
    {
        return new ReturnUrlService(new UriSigner('secret', 'fw_sig'));
    }
}
