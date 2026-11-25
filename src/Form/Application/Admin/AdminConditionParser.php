<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;

/**
 * Turns the visibility rules the admin editor sends into condition sets, naming the owner on errors.
 *
 * @internal
 */
final readonly class AdminConditionParser
{
    /**
     * @param array<string, mixed>|null $data
     */
    public function parse(?array $data, string $owner): ?ConditionSet
    {
        if ($data === null || ($data['rules'] ?? []) === []) {
            return null;
        }

        try {
            return ConditionSet::fromArray($data);
        } catch (\InvalidArgumentException $exception) {
            throw new InvalidWizardDefinition(sprintf('The visibility rule of "%s" is incomplete or invalid.', $owner), previous: $exception);
        }
    }

    /**
     * Validates the rules on repeatable row fields and choice options, and drops empty ones.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public function configWithConditions(array $config, string $owner): array
    {
        foreach (['rowFields', 'options'] as $key) {
            if (! \is_array($config[$key] ?? null)) {
                continue;
            }

            foreach ($config[$key] as $index => $item) {
                if (! \is_array($item)) {
                    continue;
                }

                /** @var array<string, mixed> $item */
                $itemOwner = sprintf('%s / %s', $owner, (string) ($item['label'] ?? $item['name'] ?? $item['value'] ?? $index));
                $item = $this->configWithConditions($item, $itemOwner);
                $conditions = $this->parse(\is_array($item['conditions'] ?? null) ? $item['conditions'] : null, $itemOwner);

                if ($conditions === null) {
                    unset($item['conditions']);
                } else {
                    $item['conditions'] = $conditions->toArray();
                }

                $config[$key][$index] = $item;
            }
        }

        return $config;
    }
}
