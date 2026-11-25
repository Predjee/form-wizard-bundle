<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Commerce;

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
    public function save(DiscountCode $code): void
    {
        $this->codes[$code->getCode()] = $code;
    }

    #[\Override]
    public function remove(DiscountCode $code): void
    {
        unset($this->codes[$code->getCode()]);
    }

    #[\Override]
    public function findByUuid(string $uuid): ?DiscountCode
    {
        foreach ($this->codes as $code) {
            if ($code->getUuid() === $uuid) {
                return $code;
            }
        }

        return null;
    }

    #[\Override]
    public function findByCode(string $code): ?DiscountCode
    {
        return $this->codes[DiscountCode::normalize($code)] ?? null;
    }

    #[\Override]
    public function findPage(int $page, int $limit, ?string $search): array
    {
        $needle = $search === null ? '' : DiscountCode::normalize($search);
        $items = array_values(array_filter(
            $this->codes,
            static fn (DiscountCode $code): bool => $needle === '' || str_contains($code->getCode(), $needle),
        ));
        usort($items, static fn (DiscountCode $a, DiscountCode $b): int => $b->getCreatedAt() <=> $a->getCreatedAt());

        return [
            'items' => \array_slice($items, max(0, $page - 1) * $limit, $limit),
            'total' => \count($items),
        ];
    }

    #[\Override]
    public function recordUse(string $code): bool
    {
        $this->recorded[] = $code;
        $found = $this->findByCode($code);

        return $found !== null && ($found->getMaxUses() === null || $found->getUses() < $found->getMaxUses());
    }
}
