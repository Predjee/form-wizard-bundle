<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime;

use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;

/**
 * The tax decision of every line of a transaction, by line key.
 *
 * @api
 * @experimental
 */
final readonly class TaxQuote
{
    /**
     * @param array<string, TaxDecision> $decisions
     */
    public function __construct(
        private array $decisions,
    ) {
    }

    /**
     * @throws \OutOfBoundsException when the quote holds no decision for the key
     */
    public function decisionFor(string $key): TaxDecision
    {
        return $this->decisions[$key] ?? throw new \OutOfBoundsException(\sprintf('The tax quote has no decision for line "%s".', $key));
    }

    /**
     * @return array<string, TaxDecision>
     */
    public function decisions(): array
    {
        return $this->decisions;
    }

    public function with(self $other): self
    {
        return new self(array_replace($this->decisions, $other->decisions));
    }
}
