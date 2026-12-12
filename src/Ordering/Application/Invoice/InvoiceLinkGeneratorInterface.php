<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Invoice;

use Yiggle\Hive\Ordering\Domain\Model\InvoiceInterface;

/**
 * @internal
 */
interface InvoiceLinkGeneratorInterface
{
    /**
     * Absolute, signed and expiring URL where the customer downloads the invoice, or null when it cannot be built.
     */
    public function generate(InvoiceInterface $invoice): ?string;
}
