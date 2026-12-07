<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Dompdf;

use Dompdf\Dompdf;
use Dompdf\Options;
use Yiggle\Hive\Commerce\Application\Invoice\InvoiceDocument;
use Yiggle\Hive\Commerce\Application\Invoice\InvoiceRendererInterface;
use Yiggle\Hive\Commerce\Application\Invoice\RenderedInvoice;
use Yiggle\Hive\Commerce\Domain\Model\Invoice;
use Yiggle\Hive\Commerce\Infrastructure\Twig\HtmlInvoiceRenderer;

/**
 * The HTML invoice printed to PDF with dompdf; active only when `dompdf/dompdf` is installed.
 *
 * @internal
 */
final readonly class PdfInvoiceRenderer implements InvoiceRendererInterface
{
    public function __construct(
        private HtmlInvoiceRenderer $html,
        private InvoiceDocument $document,
    ) {
    }

    public static function isAvailable(): bool
    {
        return class_exists(Dompdf::class);
    }

    #[\Override]
    public function render(Invoice $invoice, string $locale): RenderedInvoice
    {
        // Customer data ends up in the HTML: no remote fetches, no embedded PHP, no files outside the font cache.
        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setChroot([sys_get_temp_dir()]);
        $options->setDefaultFont('DejaVu Sans');

        $pdf = new Dompdf($options);
        $pdf->loadHtml($this->html->render($invoice, $locale)->content, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return new RenderedInvoice((string) $pdf->output(), 'application/pdf', $this->document->filename($invoice, 'pdf'));
    }
}
