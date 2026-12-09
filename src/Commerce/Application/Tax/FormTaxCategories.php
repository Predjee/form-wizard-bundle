<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Tax;

use Yiggle\Hive\Commerce\Application\OrderLine\OrderLineSourceRegistry;
use Yiggle\Hive\Form\Application\OptionSource\OptionSourceRegistry;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

/**
 * The kinds of VAT a form's prices fall under: the rate chosen on a price field, also inside repeating groups, and the
 * tax categories of sourced options. Order lines of the form's kind are only known per order, so such a form may use
 * every kind.
 *
 * @internal
 */
final readonly class FormTaxCategories
{
    public function __construct(
        private OptionSourceRegistry $optionSources,
        private OrderLineSourceRegistry $lineSources,
    ) {
    }

    /**
     * @return list<TaxCategory>
     */
    public function of(WizardFormInterface $form): array
    {
        if ($this->lineSources->servesKind($form->getKind())) {
            return TaxCategory::cases();
        }

        $categories = [];
        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $categories = [...$categories, ...self::fromConfig($field->getConfig())];
                $source = $field->getOptionSource();
                if ($source !== null) {
                    foreach ($this->optionSources->options($source) as $option) {
                        $categories[] = $option->taxCategory;
                    }
                }
            }
        }

        return array_values(array_filter(
            TaxCategory::cases(),
            static fn (TaxCategory $category): bool => \in_array($category, $categories, true),
        ));
    }

    /**
     * @param array<mixed> $config
     * @return list<TaxCategory>
     */
    private static function fromConfig(array $config): array
    {
        $categories = [];
        $own = TaxCategory::fromConfig($config['vatRate'] ?? null);
        if ($own !== null) {
            $categories[] = $own;
        }
        foreach (\is_array($config['rowFields'] ?? null) ? $config['rowFields'] : [] as $row) {
            if (\is_array($row)) {
                $categories = [...$categories, ...self::fromConfig($row)];
            }
        }

        return $categories;
    }
}
