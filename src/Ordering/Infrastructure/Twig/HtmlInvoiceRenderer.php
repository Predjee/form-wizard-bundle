<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Infrastructure\Twig;

use Twig\Environment;
use Yiggle\Hive\Ordering\Application\Invoice\InvoiceDocument;
use Yiggle\Hive\Ordering\Application\Invoice\InvoiceRendererInterface;
use Yiggle\Hive\Ordering\Application\Invoice\RenderedInvoice;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceInterface;

/**
 * The invoice as a standalone HTML page from `@YiggleHive/ordering/invoice/invoice.html.twig`, which a host
 * overrides like any bundle template.
 *
 * @internal
 */
final readonly class HtmlInvoiceRenderer implements InvoiceRendererInterface
{
    public const string TEMPLATE = '@YiggleHive/ordering/invoice/invoice.html.twig';

    public function __construct(
        private Environment $twig,
        private InvoiceDocument $document,
    ) {
    }

    #[\Override]
    public function render(InvoiceInterface $invoice, string $locale): RenderedInvoice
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
