<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * The last number given out per series and year (0 when the number format has no year). Read and raised only inside
 * the transaction that stores the invoice, so numbers never repeat or skip.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'fw_invoice_sequences')]
class InvoiceSequence
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'series', type: 'string', length: 20)]
        private string $series,
        #[ORM\Id]
        #[ORM\Column(name: 'number_year', type: 'integer')]
        private int $year,
        #[ORM\Column(name: 'last_number', type: 'integer')]
        private int $lastNumber = 0,
    ) {
    }

    public function getSeries(): string
    {
        return $this->series;
    }

    public function getYear(): int
    {
        return $this->year;
    }

    public function getLastNumber(): int
    {
        return $this->lastNumber;
    }
}
