<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Application\Admin;

use Yiggle\Hive\Discount\Domain\Model\DiscountCode;
use Yiggle\Hive\Discount\Domain\Repository\DiscountCodeRepositoryInterface;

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
            ($data['active'] ?? true) !== false ? $code->activate() : $code->deactivate();

            return;
        }

        $value = DiscountCode::normalize(\is_string($data['code'] ?? null) ? $data['code'] : '');
        if (preg_match('/^[A-Z0-9_-]{3,64}$/D', $value) !== 1) {
            throw InvalidDiscountCode::because('yiggle_hive.commerce.discount_codes.invalid_code');
        }
        $existing = $this->codes->findByCode($value);
        if ($existing !== null && $existing->getUuid() !== $code->getUuid()) {
            throw InvalidDiscountCode::because('yiggle_hive.commerce.discount_codes.duplicate_code');
        }

        $terms = DiscountTerms::fromAdmin($data);
        $code->changeCode($value)
            ->changeType($terms->type)
            ->changeValue($terms->value)
            ->changeValidity($terms->validFrom, $terms->validUntil)
            ->limitUses(is_numeric($data['maxUses'] ?? null) ? (int) $data['maxUses'] : null)
            ->restrictToForms($terms->forms)
        ;
        $terms->active ? $code->activate() : $code->deactivate();
    }
}
