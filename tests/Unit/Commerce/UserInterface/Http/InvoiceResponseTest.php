<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Commerce\UserInterface\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Commerce\Application\Invoice\RenderedInvoice;
use Yiggle\Hive\Commerce\UserInterface\Http\InvoiceResponse;

/**
 * The headers a passive scan would check on an invoice (FW-994c). The fresh-install scan runs without Commerce, so
 * these are locked here instead.
 */
final class InvoiceResponseTest extends TestCase
{
    #[DataProvider('responses')]
    public function testAnInvoiceIsServedLockedDown(Response $response): void
    {
        self::assertSame(
            "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
            $response->headers->get('Content-Security-Policy'),
        );
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        self::assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    /**
     * @return iterable<string, array{Response}>
     */
    public static function responses(): iterable
    {
        $html = new RenderedInvoice('<p>Invoice</p>', 'text/html', 'invoice.html');
        $pdf = new RenderedInvoice('%PDF', 'application/pdf', 'invoice.pdf');

        yield 'html inline for the customer' => [InvoiceResponse::inline($html)];
        yield 'pdf inline for the customer' => [InvoiceResponse::inline($pdf)];
        yield 'pdf download for the editor' => [InvoiceResponse::attachment($pdf)];
    }

    public function testTheHtmlInvoiceNamesItsCharset(): void
    {
        $response = InvoiceResponse::inline(new RenderedInvoice('<p>Invoice</p>', 'text/html', 'invoice.html'));

        self::assertSame('text/html; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertStringStartsWith('inline;', (string) $response->headers->get('Content-Disposition'));
    }
}
