<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Sample;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Pricing\FormPaymentProfileInterface;
use Yiggle\Hive\Form\Application\Pricing\NoPaymentProfile;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionFactoryInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

/**
 * @internal Builds an unsaved submission with an example answer for every field, for test mails and test webhook messages.
 */
final readonly class SampleSubmissionFactory
{
    public function __construct(
        private SubmissionFactoryInterface $factory,
        private PriceCalculatorInterface $priceCalculator,
        private TranslatorInterface $translator,
        private FieldTypeRegistryInterface $fieldTypes,
        private FormPaymentProfileInterface $payments = new NoPaymentProfile(),
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    public function create(FormInterface $form, string $email, ?string $origin): SubmissionInterface
    {
        $data = [];
        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if (! $this->fieldTypes->takesAnswers($field->getType())) {
                    continue;
                }
                $data[$step->getUuid()][$field->getName()] = $this->sample($field->getType(), $field->getConfig(), $field->getLabel(), $email);
            }
        }

        $submission = $this->factory->createNew();
        $submission->setForm($form);
        $submission->setData($data);
        $submission->setCurrency($this->payments->currency($form));
        $submission->setTotalAmountCents($this->priceCalculator->getReceipt($form, $data)->getTotalCents());
        $submission->setStatus(SubmissionStatus::Completed);
        if ($origin !== null) {
            $submission->setReturnUrl($origin . '/');
        }

        return $submission;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function sample(string $type, array $config, ?string $label, string $email): mixed
    {
        $options = \is_array($config['options'] ?? null) ? array_values($config['options']) : [];
        if ($options !== [] && \is_array($options[0]) && isset($options[0]['value'])) {
            return str_ends_with($type, 'checkbox') || ($config['multiple'] ?? false) === true ? [(string) $options[0]['value']] : (string) $options[0]['value'];
        }

        return match ($type) {
            'email' => $email,
            'checkbox', 'checkbox_with_price' => true,
            'integer', 'number' => 1,
            'date' => $this->clock->now()->format('Y-m-d'),
            'tel' => '0612345678',
            'country' => 'NL',
            'wizard_repeatable_group' => [$this->row(\is_array($config['rowFields'] ?? null) ? $config['rowFields'] : [], $email)],
            default => $this->translator->trans('yiggle_hive.mail.test_mail.sample', [
                '%field%' => $label ?: $type,
            ], 'admin'),
        };
    }

    /**
     * @param array<mixed> $rowFields
     * @return array<string, mixed>
     */
    private function row(array $rowFields, string $email): array
    {
        $row = [];
        foreach ($rowFields as $rowField) {
            if (\is_array($rowField) && \is_string($rowField['name'] ?? null) && $rowField['name'] !== '') {
                $row[$rowField['name']] = $this->sample((string) ($rowField['type'] ?? 'text'), $rowField, \is_string($rowField['label'] ?? null) ? $rowField['label'] : null, $email);
            }
        }

        return $row;
    }
}
