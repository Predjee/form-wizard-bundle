<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Invoice;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;

/**
 * Turns an issued invoice or credit note into a file. The bundle renders HTML from an overridable Twig template, and
 * PDF when `dompdf/dompdf` is installed; replace this service for another layout or format. Every value comes from
 * customer input or settings: escape it, never render it as HTML.
 *
 * @api
 */
interface InvoiceRendererInterface
{
    public function render(Invoice $invoice, string $locale): RenderedInvoice;
}
