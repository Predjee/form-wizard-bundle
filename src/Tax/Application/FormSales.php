<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application;

use Yiggle\Hive\Form\Application\OptionSource\OptionSourceRegistry;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Ordering\Application\OrderLine\OrderLineSourceRegistry;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Ordering\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;

/**
 * The sales of a form: who buys and where from the form's own answers, else the shop settings; what it sells from its
 * price fields, also inside repeating groups, and their option sources. A price without a kind sells admission, and a
 * form with order line sources may sell every kind.
 *
 * @internal
 */
final readonly class FormSales
{
    public function __construct(
        private FormPaymentSettingsRepositoryInterface $paymentSettings,
        private ShopSettingsRepositoryInterface $shopSettings,
        private OptionSourceRegistry $optionSources,
        private OrderLineSourceRegistry $lineSources,
    ) {
    }

    public function of(FormInterface $form): Sales
    {
        return new Sales(
            $this->buyersOf($form),
            $this->paymentSettings->settingsFor($form)->getSalesRegion() ?? $this->shopSettings->find()?->getSalesRegion() ?? SalesRegion::HomeCountry,
            $this->kinds($form),
        );
    }

    public function buyersOf(FormInterface $form): Buyers
    {
        return $this->paymentSettings->settingsFor($form)->getBuyers() ?? $this->shopSettings->find()?->getBuyers() ?? Buyers::Consumers;
    }

    /**
     * @return non-empty-list<SupplyKind>
     */
    private function kinds(FormInterface $form): array
    {
        if ($this->lineSources->servesKind($form->getKind())) {
            return SupplyKind::cases();
        }

        $kinds = [];
        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $kinds = [...$kinds, ...self::fromConfig($field->getConfig())];
                $source = $field->getOptionSource();
                if ($source === null) {
                    continue;
                }
                foreach ($this->optionSources->options($source) as $option) {
                    if ($option->supplyKind !== null) {
                        $kinds[] = $option->supplyKind;
                    }
                }
            }
        }

        $sold = [SupplyKind::Admission];
        foreach (SupplyKind::cases() as $kind) {
            if ($kind !== SupplyKind::Admission && \in_array($kind, $kinds, true)) {
                $sold[] = $kind;
            }
        }

        return $sold;
    }

    /**
     * @param array<mixed> $config
     * @return list<SupplyKind>
     */
    private static function fromConfig(array $config): array
    {
        $kinds = [];
        $own = SupplyKind::fromConfig($config[SupplyKind::CONFIG_KEY] ?? null);
        if ($own !== null) {
            $kinds[] = $own;
        }
        foreach (\is_array($config['rowFields'] ?? null) ? $config['rowFields'] : [] as $row) {
            if (\is_array($row)) {
                $kinds = [...$kinds, ...self::fromConfig($row)];
            }
        }

        return $kinds;
    }
}
