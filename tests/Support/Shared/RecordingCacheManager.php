<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Shared;

use Sulu\Bundle\HttpCacheBundle\Cache\CacheManagerInterface;

final class RecordingCacheManager implements CacheManagerInterface
{
    /**
     * @var list<array{string, string}>
     */
    public array $invalidatedReferences = [];

    /**
     * @param array<string, string> $headers
     */
    public function invalidatePath(string $path, array $headers = []): void
    {
    }

    public function invalidateTag(string $tag): void
    {
    }

    public function invalidateDomain(string $domain): void
    {
    }

    public function clear(): void
    {
    }

    public function invalidateReference(string $alias, string $id): void
    {
        $this->invalidatedReferences[] = [$alias, $id];
    }

    public function supportsInvalidate(): bool
    {
        return true;
    }

    public function supportsTags(): bool
    {
        return true;
    }

    public function supportsClear(): bool
    {
        return true;
    }
}
