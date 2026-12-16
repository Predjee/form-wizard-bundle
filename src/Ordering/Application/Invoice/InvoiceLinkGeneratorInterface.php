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
     * Signed and expiring; null when it cannot be built.
     */
    public function generate(InvoiceInterface $invoice): ?string;
}
