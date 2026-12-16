<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Invoice;

/**
 * @api
 */
final readonly class RenderedInvoice
{
    public function __construct(
        public string $content,
        public string $mimeType,
        public string $filename,
    ) {
    }
}
