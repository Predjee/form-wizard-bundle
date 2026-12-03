<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Cache;

use Sulu\Bundle\HttpCacheBundle\Cache\CacheManagerInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormPageCacheInvalidatorInterface;

/**
 * Sulu tags every page that embeds a form with the form's uuid through its reference store (ADR 018). Sulu only
 * defines the cache manager when a proxy client is configured; without one there is no shared cache to clear.
 *
 * @internal
 */
final readonly class SuluFormPageCacheInvalidator implements FormPageCacheInvalidatorInterface
{
    public function __construct(
        private ?CacheManagerInterface $cacheManager = null,
    ) {
    }

    #[\Override]
    public function invalidate(string $formUuid): void
    {
        $this->cacheManager?->invalidateReference(FormAdminKeys::RESOURCE_KEY, $formUuid);
    }
}
