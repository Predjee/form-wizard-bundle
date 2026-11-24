<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Service;

use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\PriceAwareFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionSet;

/**
 * Finds configuration problems the public form silently tolerates: rules pointing to fields or options that
 * no longer exist, mails without receivers and prices that cannot be charged.
 *
 * @internal
 */
final readonly class WizardDefinitionValidator
{
    public function __construct(
        private WizardFieldTypeRegistryInterface $fieldTypes,
        private ?PaymentProviderRegistryInterface $paymentProviders = null,
        private ?FormPaymentSettingsRepositoryInterface $paymentSettings = null,
    ) {
    }

    /**
     * @return list<string>
     */
    public function validate(WizardFormInterface $form): array
    {
        $problems = [];
        $fields = $this->fieldIndex($form);
        $hasPrices = false;

        foreach ($form->getOrderedSteps() as $step) {
            $stepLabel = \sprintf('step "%s"', $step->getTitle());
            $problems = [...$problems, ...$this->conditionProblems($step->getConditions(), $fields, $stepLabel)];

            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $label = \sprintf('field "%s" in %s', $field->getLabel() ?: $field->getName(), $stepLabel);
                $config = $field->getConfig();

                if (! $this->fieldTypes->has($field->getType())) {
                    $problems[] = \sprintf('%s has the unknown type "%s".', ucfirst($label), $field->getType());
                    continue;
                }

                $problems = [...$problems, ...$this->conditionProblems($stepField->getConditions(), $fields, $label)];

                foreach (\is_array($config['options'] ?? null) ? $config['options'] : [] as $option) {
                    if (\is_array($option)) {
                        $optionLabel = \sprintf('option "%s" of %s', \is_scalar($option['label'] ?? null) ? $option['label'] : '?', $label);
                        $problems = [...$problems, ...$this->conditionProblems($this->conditions($option['conditions'] ?? null), $fields, $optionLabel)];
                        $problems = [...$problems, ...$this->priceProblems($option['price'] ?? null, $optionLabel)];
                    }
                }

                $rowNames = [];
                foreach (\is_array($config['rowFields'] ?? null) ? $config['rowFields'] : [] as $row) {
                    if (\is_array($row) && \is_string($row['name'] ?? null)) {
                        $rowNames[$row['name']] = $row;
                    }
                }
                foreach ($rowNames as $rowName => $row) {
                    $rowLabel = \sprintf('row field "%s" of %s', $rowName, $label);
                    $problems = [...$problems, ...$this->conditionProblems($this->conditions($row['conditions'] ?? null), $fields, $rowLabel, array_keys($rowNames))];
                    $problems = [...$problems, ...$this->priceProblems($row['price'] ?? null, $rowLabel)];
                }

                $problems = [...$problems, ...$this->priceProblems($config['price'] ?? null, $label)];
                $problems = [...$problems, ...$this->priceProblems($stepField->getBasePrice(), $label)];

                $handler = $this->fieldTypes->get($field->getType());
                $hasPrices = $hasPrices || $handler instanceof PriceAwareFieldTypeHandlerInterface || array_any(
                    $rowNames,
                    fn (array $row): bool => \is_string($row['type'] ?? null) && $this->fieldTypes->has($row['type']) && $this->fieldTypes->get($row['type']) instanceof PriceAwareFieldTypeHandlerInterface,
                );
            }
        }

        foreach ($form->getMailSettings()->getReceivers() as $index => $receiver) {
            $receiverLabel = \sprintf('receiver %d (%s)', $index + 1, $receiver['email']);
            if (filter_var($receiver['email'], \FILTER_VALIDATE_EMAIL) === false) {
                $problems[] = \sprintf('%s is not a valid e-mail address.', ucfirst($receiverLabel));
            }
            $problems = [...$problems, ...$this->conditionProblems($this->conditions($receiver['conditions'] ?? null), $fields, $receiverLabel)];
        }

        foreach ($form->getMailSettings()->getCustomerTextBlocks() as $index => $block) {
            $problems = [...$problems, ...$this->conditionProblems($this->conditions($block['conditions'] ?? null), $fields, \sprintf('extra customer text %d', $index + 1))];
        }

        if (! $form->getMailSettings()->isDisableAdminMails() && $form->getMailSettings()->getReceivers() === []) {
            $problems[] = 'The mail to us is enabled, but there are no receivers.';
        }

        if (! $form->getMailSettings()->isDisableCustomerMails() && ($form->getMailSettings()->getCustomerEmailToField() ?? '') === '') {
            $problems[] = 'The mail to the customer is enabled, but no e-mail field is chosen to send it to.';
        }

        return [...$problems, ...$this->paymentProblems($form, $hasPrices)];
    }

    /**
     * @return list<string>
     */
    private function paymentProblems(WizardFormInterface $form, bool $hasPrices): array
    {
        // Without commerce a stored payment mode is ignored, see CommerceFeature::collectsPayment().
        if ($this->paymentProviders === null || $this->paymentSettings === null) {
            return [];
        }

        $settings = $this->paymentSettings->settingsFor($form);
        if ($settings->getPaymentMode() === PaymentMode::None) {
            return [];
        }

        $problems = $this->priceProblems($settings->getFixedAmount(), 'the fixed amount');
        $provider = $settings->getPaymentProvider();
        if ($provider === null || $provider === '') {
            $problems[] = 'Payment is enabled, but no payment provider is chosen.';
        } elseif (! \array_key_exists($provider, $this->paymentProviders->all())) {
            $problems[] = \sprintf('The payment provider "%s" is not installed.', $provider);
        } elseif (! \array_key_exists($provider, $this->paymentProviders->enabled())) {
            $problems[] = \sprintf('The payment provider "%s" is not enabled.', $provider);
        }

        if (! $hasPrices && ($settings->getFixedAmount() ?? '') === '') {
            $problems[] = 'Payment is enabled, but the form has no prices or fixed amount.';
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function priceProblems(mixed $price, string $owner): array
    {
        if ($price === null || $price === '') {
            return [];
        }

        $normalized = \is_string($price) ? str_replace(['€', ' ', ','], ['', '', '.'], trim($price)) : $price;
        if (! is_numeric($normalized)) {
            return [\sprintf('The price of %s is not a number.', $owner)];
        }

        return (float) $normalized < 0 ? [\sprintf('The price of %s is negative.', $owner)] : [];
    }

    /**
     * @param array<string, array<string, array{options: list<string>|null}>> $fields
     * @param list<string> $rowFields
     * @return list<string>
     */
    private function conditionProblems(?ConditionSet $conditions, array $fields, string $owner, array $rowFields = []): array
    {
        $problems = [];
        foreach ($conditions->rules ?? [] as $rule) {
            $reference = $rule->field;
            if ($reference->stepUuid === ConditionFieldReference::CURRENT_ROW) {
                if (! \in_array($reference->fieldName, $rowFields, true)) {
                    $problems[] = \sprintf('A rule of %s refers to the row field "%s", which no longer exists.', $owner, $reference->fieldName);
                }
                continue;
            }

            $source = $fields[$reference->stepUuid][$reference->fieldName] ?? null;
            if ($source === null) {
                $problems[] = \sprintf('A rule of %s refers to the field "%s", which no longer exists.', $owner, $reference->fieldName);
                continue;
            }

            $options = $source['options'];
            if ($options === null || ! \in_array($rule->operator, [ConditionOperator::Is, ConditionOperator::IsNot, ConditionOperator::IsOneOf, ConditionOperator::IsNoneOf], true)) {
                continue;
            }
            foreach (\is_array($rule->value) ? $rule->value : [$rule->value] as $value) {
                if (\is_scalar($value) && ! \in_array((string) $value, $options, true)) {
                    $problems[] = \sprintf('A rule of %s refers to the option "%s" of "%s", which no longer exists.', $owner, (string) $value, $reference->fieldName);
                }
            }
        }

        return $problems;
    }

    /**
     * Option values per field, or null for fields without a fixed list of options.
     *
     * @return array<string, array<string, array{options: list<string>|null}>>
     */
    private function fieldIndex(WizardFormInterface $form): array
    {
        $index = [];
        foreach ($form->getOrderedSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $config = $stepField->getField()->getConfig();
                $options = null;
                if (\is_array($config['options'] ?? null)) {
                    $options = [];
                    foreach ($config['options'] as $option) {
                        if (\is_array($option) && \is_scalar($option['value'] ?? null)) {
                            $options[] = (string) $option['value'];
                        }
                    }
                }
                $index[$step->getUuid()][$stepField->getField()->getName()] = [
                    'options' => $options,
                ];
            }
        }

        return $index;
    }

    private function conditions(mixed $data): ?ConditionSet
    {
        if (! \is_array($data) || ($data['rules'] ?? []) === []) {
            return null;
        }

        try {
            /** @var array<string, mixed> $data */
            return ConditionSet::fromArray($data);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
