<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Tax\Official;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * When the official rates were last checked and whether that worked, for the processing dashboard. Kept in the
 * application cache: after a cache clear the dashboard shows the check as not run until the next run.
 *
 * @internal
 */
final readonly class TaxRateCheckLog
{
    private const string KEY = 'yiggle_hive.tax_rate_check.last_run';

    public function __construct(
        #[Autowire(service: 'cache.app')]
        private CacheItemPoolInterface $cache,
    ) {
    }

    public function succeeded(\DateTimeImmutable $at): void
    {
        $this->save([
            'at' => $at->format(\DATE_ATOM),
            'failed' => false,
        ]);
    }

    public function failed(\DateTimeImmutable $at): void
    {
        $this->save([
            'at' => $at->format(\DATE_ATOM),
            'failed' => true,
        ]);
    }

    /**
     * @return array{at: \DateTimeImmutable, failed: bool}|null null when no run is known
     */
    public function last(): ?array
    {
        $value = $this->cache->getItem(self::KEY)->get();
        if (! \is_array($value) || ! \is_string($value['at'] ?? null) || ! \is_bool($value['failed'] ?? null)) {
            return null;
        }
        $at = \DateTimeImmutable::createFromFormat(\DATE_ATOM, $value['at']);

        return $at === false ? null : [
            'at' => $at,
            'failed' => $value['failed'],
        ];
    }

    /**
     * @param array{at: string, failed: bool} $value
     */
    private function save(array $value): void
    {
        $item = $this->cache->getItem(self::KEY);
        $item->set($value);
        $this->cache->save($item);
    }
}
