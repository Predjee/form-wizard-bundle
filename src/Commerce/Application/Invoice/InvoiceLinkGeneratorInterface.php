<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Invoice;

use Yiggle\Hive\Commerce\Domain\Model\Invoice;

/**
 * @internal
 */
interface InvoiceLinkGeneratorInterface
{
    /**
     * Absolute, signed and expiring URL where the customer downloads the invoice, or null when it cannot be built.
     */
    public function generate(Invoice $invoice): ?string;
}
