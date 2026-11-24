<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Discount;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeRepositoryInterface;

final class InMemoryDiscountCodes implements DiscountCodeRepositoryInterface
{
    /**
     * @var list<string>
     */
    public array $recorded = [];

    /**
     * @var array<string, DiscountCode>
     */
    private array $codes = [];

    public function __construct(DiscountCode ...$codes)
    {
        foreach ($codes as $code) {
            $this->codes[$code->getCode()] = $code;
        }
    }

    #[\Override]
    public function findByCode(string $code): ?DiscountCode
    {
        return $this->codes[DiscountCode::normalize($code)] ?? null;
    }

    #[\Override]
    public function recordUse(string $code): bool
    {
        $this->recorded[] = $code;
        $found = $this->findByCode($code);

        return $found !== null && ($found->getMaxUses() === null || $found->getUses() < $found->getMaxUses());
    }
}
