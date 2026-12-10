<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\WizardMount;

use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * Finds the wizards a page's resolved content selects, keyed by the block they sit in (or their property path
 * outside a block), so a page can mount the same wizard in two blocks.
 *
 * @internal
 */
final readonly class HybridWizardMountResolver
{
    /**
     * @param array<string, mixed> $suluParameters
     *
     * @return list<WizardMount>
     */
    public function resolve(array $suluParameters): array
    {
        $content = $suluParameters['content'] ?? null;
        if (! \is_array($content)) {
            return [];
        }

        $mounts = [];
        $this->walk($content, '', null, $mounts);

        return array_values($mounts);
    }

    /**
     * @param array<mixed> $node
     * @param array<string, WizardMount> $mounts
     */
    private function walk(array $node, string $path, ?string $blockId, array &$mounts): void
    {
        if (isset($node['_id']) && \is_string($node['_id']) && $node['_id'] !== '') {
            $blockId = $node['_id'];
        }

        foreach ($node as $key => $value) {
            $nextPath = $path === '' ? (string) $key : $path . '.' . $key;

            if ($value instanceof WizardFormInterface) {
                $mountKey = $blockId ?? $nextPath;
                $mounts[$mountKey . '|' . $value->getUuid()] = new WizardMount($mountKey, $value->getUuid());
            } elseif (\is_array($value)) {
                $this->walk($value, $nextPath, $blockId, $mounts);
            }
        }
    }
}
