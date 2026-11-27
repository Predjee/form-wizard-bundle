<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountType;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeRepositoryInterface;

/**
 * Validates the admin's discount code data and writes it onto the code.
 *
 * @internal
 */
final readonly class DiscountCodeDataMapper
{
    public function __construct(
        private DiscountCodeRepositoryInterface $codes,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidDiscountCode
     */
    public function apply(DiscountCode $code, array $data): void
    {
        $value = DiscountCode::normalize(\is_string($data['code'] ?? null) ? $data['code'] : '');
        if (preg_match('/^[A-Z0-9_-]{3,64}$/D', $value) !== 1) {
            throw InvalidDiscountCode::because('yiggle_form_wizard.commerce.discount_codes.invalid_code');
        }
        $existing = $this->codes->findByCode($value);
        if ($existing !== null && $existing->getUuid() !== $code->getUuid()) {
            throw InvalidDiscountCode::because('yiggle_form_wizard.commerce.discount_codes.duplicate_code');
        }

        $type = DiscountType::tryFrom(\is_string($data['type'] ?? null) ? $data['type'] : '') ?? DiscountType::Percentage;
        $amount = is_numeric($data['value'] ?? null) ? (float) $data['value'] : 0.0;
        $cents = $type === DiscountType::Percentage ? (int) round($amount) : (int) round($amount * 100);
        if ($cents <= 0 || ($type === DiscountType::Percentage && $cents > 100)) {
            throw InvalidDiscountCode::because('yiggle_form_wizard.commerce.discount_codes.invalid_value');
        }

        $forms = [];
        foreach (\is_array($data['forms'] ?? null) ? $data['forms'] : [] as $form) {
            if (\is_string($form) && $form !== '') {
                $forms[] = $form;
            }
        }

        $code->setCode($value)
            ->setType($type)
            ->setValue($cents)
            ->setValidFrom($this->date($data['validFrom'] ?? null))
            ->setValidUntil($this->date($data['validUntil'] ?? null))
            ->setMaxUses(is_numeric($data['maxUses'] ?? null) ? (int) $data['maxUses'] : null)
            ->setForms($forms)
            ->setActive(($data['active'] ?? true) !== false);
    }

    private function date(mixed $value): ?\DateTimeImmutable
    {
        if (! \is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw InvalidDiscountCode::because('yiggle_form_wizard.commerce.discount_codes.invalid_date');
        }
    }
}
