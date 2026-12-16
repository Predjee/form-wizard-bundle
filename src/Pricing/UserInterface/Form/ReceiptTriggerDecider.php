<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\UserInterface\Form;

use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Pricing\Application\FieldType\FieldPriceRegistry;

/**
 * @internal
 */
final readonly class ReceiptTriggerDecider
{
    public function __construct(
        private FieldPriceRegistry $prices,
    ) {
    }

    /**
     * @param array<string,mixed> $config
     */
    public function shouldAttach(string $fieldType, array $config): bool
    {
        // The customer's billing answers decide the tax and whether the receipt shows the business view.
        if (FieldRole::fromConfig($config['role'] ?? null)?->isForPayments() === true) {
            return true;
        }

        return $this->prices->of($fieldType)?->triggersReceiptUpdate($config) ?? false;
    }

    /**
     * @param array<string,mixed> $attr
     * @return array<string,mixed>
     */
    public function withReceiptTriggerAttr(array $attr): array
    {
        $action = 'change->yiggle--hive-bundle--receipt-trigger#update input->yiggle--hive-bundle--receipt-trigger#update';

        $existing = (string) ($attr['data-action'] ?? '');

        if ($existing === '') {
            $attr['data-action'] = $action;
            return $attr;
        }

        $parts = array_values(array_filter(preg_split('/\s+/', $existing) ?: []));
        foreach (preg_split('/\s+/', $action) ?: [] as $needed) {
            if ($needed !== '' && ! in_array($needed, $parts, true)) {
                $parts[] = $needed;
            }
        }

        $attr['data-action'] = implode(' ', $parts);
        return $attr;
    }
}
