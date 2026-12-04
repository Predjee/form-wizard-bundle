<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Invoice;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;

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
