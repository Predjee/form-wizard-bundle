<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Invoice;

use Yiggle\Hive\Ordering\Domain\Model\InvoiceInterface;

/**
 * Turns an issued invoice or credit note into a file. The bundle renders HTML from an overridable Twig template, and
 * PDF when `dompdf/dompdf` is installed; replace this service for another layout or format. Every value comes from
 * customer input or settings: escape it, never render it as HTML.
 *
 * @api
 * @experimental
 */
interface InvoiceRendererInterface
{
    public function render(InvoiceInterface $invoice, string $locale): RenderedInvoice;
}
