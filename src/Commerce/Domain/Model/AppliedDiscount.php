<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Model;

/**
 * The discount as it was when the submission was made; stored with the answers so later changes to the code
 * (or its expiry) never change an existing receipt.
 *
 * @internal
 */
final readonly class AppliedDiscount
{
    /**
     * @param int $value percentage (1–100) or a fixed amount in cents
     * @param string|null $hold the visitor holding a single-use code while the payment is open
     */
    public function __construct(
        public string $code,
        public DiscountType $type,
        public int $value,
        public ?string $hold = null,
    ) {
    }

    public function heldBy(string $holder): self
    {
        return new self($this->code, $this->type, $this->value, $holder);
    }

    /**
     * Percentages round half up on the whole order; the discount never exceeds the total.
     */
    public function amountFor(int $totalCents): int
    {
        if ($totalCents <= 0) {
            return 0;
        }

        $amount = match ($this->type) {
            DiscountType::Percentage => intdiv($totalCents * max(0, min(100, $this->value)) + 50, 100),
            DiscountType::Fixed => max(0, $this->value),
        };

        return min($amount, $totalCents);
    }

    /**
     * @return array{code: string, type: string, value: int, hold?: string}
     */
    public function toArray(): array
    {
        $data = [
            'code' => $this->code,
            'type' => $this->type->value,
            'value' => $this->value,
        ];
        if ($this->hold !== null) {
            $data['hold'] = $this->hold;
        }

        return $data;
    }

    public static function fromArray(mixed $data): ?self
    {
        if (! \is_array($data) || ! \is_string($data['code'] ?? null) || ! \is_int($data['value'] ?? null)) {
            return null;
        }
        $type = DiscountType::tryFrom(\is_string($data['type'] ?? null) ? $data['type'] : '');

        $hold = \is_string($data['hold'] ?? null) ? $data['hold'] : null;

        return $type === null ? null : new self($data['code'], $type, $data['value'], $hold);
    }
}
