<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application\FieldType;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\Model\FieldConfig;
use Yiggle\Hive\Pricing\Domain\FieldType\FieldPriceInterface;
use Yiggle\Hive\Pricing\Domain\FieldType\PriceItem;
use Yiggle\Hive\Shared\Domain\Money\Currency;

/**
 * Answering yes costs the price; the receipt also names a no.
 *
 * @internal
 */
#[AsFieldType(CoreFieldType::RADIO_WITH_PRICE)]
final readonly class RadioPrice implements FieldPriceInterface
{
    private const string YES = '1';

    private const string NO = '0';

    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    #[\Override]
    public function priceItems(array $config, mixed $value, Currency $currency): array
    {
        $cents = $currency->toMinor(FieldConfig::of($config)->get('price'));

        return (string) $value === self::YES && $cents > 0 ? [new PriceItem(1, $cents, description: $this->receiptDescription($config, $value, $currency))] : [];
    }

    #[\Override]
    public function receiptDescription(array $config, mixed $value, Currency $currency): ?string
    {
        return match ((string) $value) {
            self::YES => FieldConfig::of($config)->nullableString('receiptLabelYes') ?? $this->translator->trans('yiggle_hive.form.receipt.radio_yes', [], 'yiggle_hive'),
            self::NO => FieldConfig::of($config)->nullableString('receiptLabelNo') ?? $this->translator->trans('yiggle_hive.form.receipt.radio_no', [], 'yiggle_hive'),
            default => null,
        };
    }

    #[\Override]
    public function triggersReceiptUpdate(array $config): bool
    {
        return Currency::isPositive(FieldConfig::of($config)->get('price'));
    }
}
