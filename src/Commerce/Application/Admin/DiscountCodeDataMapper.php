<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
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
        // A code of a series takes everything from its series; it can only be switched off on its own.
        if ($code->getSeries() !== null) {
            $code->setActive(($data['active'] ?? true) !== false);

            return;
        }

        $value = DiscountCode::normalize(\is_string($data['code'] ?? null) ? $data['code'] : '');
        if (preg_match('/^[A-Z0-9_-]{3,64}$/D', $value) !== 1) {
            throw InvalidDiscountCode::because('yiggle_form_wizard.commerce.discount_codes.invalid_code');
        }
        $existing = $this->codes->findByCode($value);
        if ($existing !== null && $existing->getUuid() !== $code->getUuid()) {
            throw InvalidDiscountCode::because('yiggle_form_wizard.commerce.discount_codes.duplicate_code');
        }

        $terms = DiscountTerms::fromAdmin($data);
        $code->setCode($value)
            ->setType($terms->type)
            ->setValue($terms->value)
            ->setValidFrom($terms->validFrom)
            ->setValidUntil($terms->validUntil)
            ->setMaxUses(is_numeric($data['maxUses'] ?? null) ? (int) $data['maxUses'] : null)
            ->setForms($terms->forms)
            ->setActive($terms->active);
    }
}
