<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Shared\Domain\Money;

/**
 * An amount in whole cents of one ISO 4217 currency. Amounts in different currencies never add up.
 *
 * @api
 */
final readonly class Money
{
    public string $currency;

    public function __construct(
        public int $cents,
        string $currency,
    ) {
        $currency = strtoupper($currency);
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not an ISO 4217 currency code.', $currency));
        }
        $this->currency = $currency;
    }

    public static function zero(string $currency): self
    {
        return new self(0, $currency);
    }

    public function add(self $other): self
    {
        if ($other->currency !== $this->currency) {
            throw new \InvalidArgumentException(\sprintf('Cannot add %s to %s.', $other->currency, $this->currency));
        }

        return new self($this->cents + $other->cents, $this->currency);
    }

    public function negate(): self
    {
        return new self(-$this->cents, $this->currency);
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents && $this->currency === $other->currency;
    }
}
