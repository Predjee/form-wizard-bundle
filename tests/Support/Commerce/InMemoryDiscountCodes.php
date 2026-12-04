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
     * Holder and end of the hold per code.
     *
     * @var array<string, array{0: string, 1: \DateTimeImmutable}>
     */
    public array $holds = [];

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
    public function add(DiscountCode $code): void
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
    public function findPage(int $page, int $limit, ?string $search, ?string $seriesUuid = null, array $deniedForms = []): array
    {
        $needle = $search === null ? '' : DiscountCode::normalize($search);
        $items = array_values(array_filter(
            $this->codes,
            static fn (DiscountCode $code): bool => ($needle === '' || str_contains($code->getCode(), $needle))
                && $code->getSeries()?->getUuid() === $seriesUuid
                && array_intersect($code->getForms(), $deniedForms) === [],
        ));
        usort($items, static fn (DiscountCode $a, DiscountCode $b): int => $b->getCreatedAt() <=> $a->getCreatedAt());

        return [
            'items' => \array_slice($items, max(0, $page - 1) * $limit, $limit),
            'total' => \count($items),
        ];
    }

    #[\Override]
    public function existingCodes(array $codes): array
    {
        return array_values(array_filter($codes, fn (string $code): bool => isset($this->codes[$code])));
    }

    #[\Override]
    public function recordUse(string $code, string $submissionUuid): bool
    {
        $this->recorded[] = $code;
        $found = $this->findByCode($code);

        return $found !== null && ($found->getMaxUses() === null || $found->getUses() < $found->getMaxUses());
    }

    #[\Override]
    public function hold(string $code, string $holder, \DateTimeImmutable $until, \DateTimeImmutable $now): bool
    {
        $current = $this->holds[DiscountCode::normalize($code)] ?? null;
        if ($this->findByCode($code) === null || ($current !== null && $current[0] !== $holder && $current[1] >= $now)) {
            return false;
        }
        $this->holds[DiscountCode::normalize($code)] = [$holder, $until];

        return true;
    }

    #[\Override]
    public function release(string $code, string $holder): void
    {
        if (($this->holds[DiscountCode::normalize($code)][0] ?? null) === $holder) {
            unset($this->holds[DiscountCode::normalize($code)]);
        }
    }

    #[\Override]
    public function usageBySeries(array $seriesUuids): array
    {
        $usage = [];
        foreach ($this->codes as $code) {
            $series = $code->getSeries()?->getUuid();
            if ($series !== null && \in_array($series, $seriesUuids, true)) {
                $usage[$series] ??= [
                    'total' => 0,
                    'used' => 0,
                ];
                ++$usage[$series]['total'];
                $usage[$series]['used'] += $code->getUses() > 0 ? 1 : 0;
            }
        }

        return $usage;
    }

    #[\Override]
    public function iterateSeries(string $seriesUuid): iterable
    {
        return array_values(array_filter($this->codes, static fn (DiscountCode $code): bool => $code->getSeries()?->getUuid() === $seriesUuid));
    }

    #[\Override]
    public function removeSeriesCodes(string $seriesUuid): void
    {
        $this->codes = array_filter($this->codes, static fn (DiscountCode $code): bool => $code->getSeries()?->getUuid() !== $seriesUuid);
    }
}
