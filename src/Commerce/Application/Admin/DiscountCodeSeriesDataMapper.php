<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Commerce\Domain\Discount\DiscountCodeGenerator;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCodeSeries;

/**
 * Validates the admin's series data and writes it onto the series; the number of codes to make is validated here too.
 *
 * @internal
 */
final readonly class DiscountCodeSeriesDataMapper
{
    private const int MAX_NAME_LENGTH = 120;

    public function __construct(
        #[Autowire(param: 'yiggle_form_wizard.commerce.discount_codes.max_codes_per_run')]
        private int $maxCodesPerRun = 10000,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @throws InvalidDiscountCode
     */
    public function apply(DiscountCodeSeries $series, array $data): void
    {
        $name = trim(\is_string($data['name'] ?? null) ? $data['name'] : '');
        if ($name === '' || mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw InvalidDiscountCode::because('yiggle_form_wizard.commerce.discount_series.invalid_name');
        }

        $terms = DiscountTerms::fromAdmin($data);
        $series->setName($name)
            ->setType($terms->type)
            ->setValue($terms->value)
            ->setValidFrom($terms->validFrom)
            ->setValidUntil($terms->validUntil)
            ->setForms($terms->forms)
            ->setActive($terms->active);
    }

    /**
     * The look of the codes, chosen once when the series is created.
     *
     * @param array<string, mixed> $data
     * @throws InvalidDiscountCode
     */
    public function applyCodeFormat(DiscountCodeSeries $series, array $data): void
    {
        $length = is_numeric($data['codeLength'] ?? null) ? (int) $data['codeLength'] : DiscountCodeGenerator::DEFAULT_LENGTH;
        if ($length < DiscountCodeGenerator::MIN_LENGTH || $length > DiscountCodeGenerator::MAX_LENGTH) {
            throw InvalidDiscountCode::because('yiggle_form_wizard.commerce.discount_series.invalid_length');
        }

        try {
            $series->setCodeFormat(\is_string($data['prefix'] ?? null) ? $data['prefix'] : '', $length);
        } catch (\InvalidArgumentException) {
            throw InvalidDiscountCode::because('yiggle_form_wizard.commerce.discount_series.invalid_prefix');
        }
    }

    /**
     * How many codes to make: required when creating a series, optional when adding to one.
     *
     * @throws InvalidDiscountCode
     */
    public function count(mixed $value, bool $required): int
    {
        if (! $required && ($value === null || $value === '' || $value === 0 || $value === '0')) {
            return 0;
        }

        $count = is_numeric($value) && (float) $value === floor((float) $value) ? (int) $value : 0;
        if ($count < 1 || $count > $this->maxCodesPerRun) {
            throw InvalidDiscountCode::because('yiggle_form_wizard.commerce.discount_series.invalid_count', [
                '{max}' => $this->maxCodesPerRun,
            ]);
        }

        return $count;
    }
}
