<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Pricing;

use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\FieldType\PriceAwareFieldTypeHandlerInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * Whether a form's questions carry a price: a price field, also inside a repeating group, or a base price on
 * a question. A fixed amount and order lines are commerce settings and come on top, see `FormPaymentProfileInterface`.
 *
 * @internal
 */
final readonly class FormPrices
{
    public function __construct(
        private FieldTypeRegistryInterface $fieldTypes,
    ) {
    }

    public function onFields(FormInterface $form): bool
    {
        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if ($this->priced($field->getType()) || self::positive($stepField->getBasePrice())) {
                    return true;
                }
                foreach (\is_array($field->getConfig()['rowFields'] ?? null) ? $field->getConfig()['rowFields'] : [] as $row) {
                    if (\is_array($row) && \is_string($row['type'] ?? null) && $this->priced($row['type'])) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    private function priced(string $type): bool
    {
        return $this->fieldTypes->has($type) && $this->fieldTypes->get($type) instanceof PriceAwareFieldTypeHandlerInterface;
    }

    private static function positive(?string $amount): bool
    {
        return $amount !== null && is_numeric($amount) && (float) $amount > 0;
    }
}
