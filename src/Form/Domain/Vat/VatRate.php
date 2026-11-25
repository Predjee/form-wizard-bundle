<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Vat;

/**
 * @internal
 */
enum VatRate: string
{
    case Standard = '21';
    case Reduced = '9';
    case Zero = '0';
    case Exempt = 'exempt';

    public function percentage(): int
    {
        return $this === self::Exempt ? 0 : (int) $this->value;
    }
}
