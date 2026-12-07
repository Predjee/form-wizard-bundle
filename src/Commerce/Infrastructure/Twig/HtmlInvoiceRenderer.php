<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Twig;

use Twig\Environment;
use Yiggle\Hive\Commerce\Application\Invoice\InvoiceDocument;
use Yiggle\Hive\Commerce\Application\Invoice\InvoiceRendererInterface;
use Yiggle\Hive\Commerce\Application\Invoice\RenderedInvoice;
use Yiggle\Hive\Commerce\Domain\Model\Invoice;

/**
 * The invoice as a standalone HTML page from `@YiggleHive/commerce/invoice/invoice.html.twig`, which a host
 * overrides like any bundle template.
 *
 * @internal
 */
final readonly class HtmlInvoiceRenderer implements InvoiceRendererInterface
{
    public const string TEMPLATE = '@YiggleHive/commerce/invoice/invoice.html.twig';

    public function __construct(
        private Environment $twig,
        private InvoiceDocument $document,
    ) {
    }

    #[\Override]
    public function render(Invoice $invoice, string $locale): RenderedInvoice
    {
        return new RenderedInvoice(
            $this->twig->render(self::TEMPLATE, [
                'invoice' => $this->document->of($invoice, $locale),
                'locale' => $locale,
            ]),
            'text/html',
            $this->document->filename($invoice, 'html'),
        );
    }
}
