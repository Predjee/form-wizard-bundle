<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Invoice;

/**
 * An invoice or credit note as a file: its bytes, type and the name to save it under.
 *
 * @api
 * @experimental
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
