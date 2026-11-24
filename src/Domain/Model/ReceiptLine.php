<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Model;

use Symfony\Component\Validator\Constraints as Assert;
use Yiggle\FormWizardBundle\Domain\Model\Vat\VatPart;

final readonly class ReceiptLine
{
    public function __construct(
        #[Assert\NotBlank]
        public string $label,
        #[Assert\NotNull]
        public int $amountCents,
        public ?string $description = null,
        public ?string $groupKey = null,
        public ?string $groupTitle = null,
        public ?string $itemTitle = null,
        /**
         * VAT in this line per rate; empty when no rate is configured.
         *
         * @var list<VatPart>
         */
        public array $vatParts = [],
    ) {
    }

    public function getPriceCents(): int
    {
        return $this->amountCents;
    }
}
