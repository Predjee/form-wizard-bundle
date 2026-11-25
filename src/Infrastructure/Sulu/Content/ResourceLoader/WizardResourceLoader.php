<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Content\ResourceLoader;

use Sulu\Content\Application\ResourceLoader\Loader\ResourceLoaderInterface;
use Yiggle\FormWizardBundle\Form\Application\Content\FormContentKeys;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;

/**
 * @internal
 */
final class WizardResourceLoader implements ResourceLoaderInterface
{
    public const RESOURCE_LOADER_KEY = FormContentKeys::RESOURCE_LOADER;

    public function __construct(
        private readonly WizardFormRepositoryInterface $wizardFormRepository,
    ) {
    }

    #[\Override]
    public function load(array $ids, ?string $locale, array $params = []): array
    {
        $cleanIds = array_map(static fn (int|string $id): string => (string) $id, array_values($ids));

        if (empty($cleanIds)) {
            return [];
        }

        $results = $this->wizardFormRepository->findByUuids($cleanIds);

        $mappedResults = [];
        foreach ($results as $wizard) {
            $mappedResults[$wizard->getUuid()] = $wizard;
        }

        return $mappedResults;
    }

    #[\Override]
    public static function getKey(): string
    {
        return self::RESOURCE_LOADER_KEY;
    }
}
