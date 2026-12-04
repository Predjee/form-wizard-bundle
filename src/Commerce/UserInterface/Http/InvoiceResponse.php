<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\UserInterface\Http;

use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Commerce\Application\Invoice\RenderedInvoice;

/**
 * An invoice file that is never cached or indexed. An HTML invoice runs no script and loads nothing: its only
 * allowance is the inline stylesheet of the template.
 *
 * @internal
 */
final class InvoiceResponse
{
    public static function inline(RenderedInvoice $invoice): Response
    {
        return self::response($invoice, HeaderUtils::DISPOSITION_INLINE);
    }

    public static function attachment(RenderedInvoice $invoice): Response
    {
        return self::response($invoice, HeaderUtils::DISPOSITION_ATTACHMENT);
    }

    private static function response(RenderedInvoice $invoice, string $disposition): Response
    {
        $response = new Response($invoice->content, Response::HTTP_OK, [
            'Content-Type' => $invoice->mimeType . ($invoice->mimeType === 'text/html' ? '; charset=UTF-8' : ''),
            'Content-Disposition' => HeaderUtils::makeDisposition($disposition, $invoice->filename),
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
