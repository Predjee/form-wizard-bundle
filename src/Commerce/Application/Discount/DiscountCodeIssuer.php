<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Discount;

use Yiggle\FormWizardBundle\Commerce\Domain\Discount\DiscountCodeGenerator;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCodeSeries;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeRepositoryInterface;

/**
 * Adds generated codes to a series, each unique across all codes; a clash with an existing code is drawn again.
 *
 * @internal
 */
final readonly class DiscountCodeIssuer
{
    // With 40+ bits per code a clash is already rare; running out of rounds means something else is wrong.
    private const int MAX_ROUNDS = 10;

    /**
     * @var \Closure(string, int): string
     */
    private \Closure $draw;

    /**
     * @param (\Closure(string, int): string)|null $draw draws one code for a prefix and length; random by default
     */
    public function __construct(
        private DiscountCodeRepositoryInterface $codes,
        ?\Closure $draw = null,
    ) {
        $this->draw = $draw ?? new DiscountCodeGenerator()->generate(...);
    }

    /**
     * Registers codes in the format of the series without writing them; the caller flushes.
     *
     * @return list<DiscountCode>
     * @throws \InvalidArgumentException for a count below one
     */
    public function issue(DiscountCodeSeries $series, int $count): array
    {
        if ($count < 1) {
            throw new \InvalidArgumentException('At least one code is issued.');
        }
        $prefix = $series->getPrefix();
        $length = $series->getCodeLength();

        $unique = [];
        for ($round = 0; \count($unique) < $count; ++$round) {
            if ($round === self::MAX_ROUNDS) {
                throw new \RuntimeException(\sprintf('Could not find %d unused discount codes.', $count));
            }

            $candidates = [];
            while (\count($unique) + \count($candidates) < $count) {
                $code = DiscountCode::normalize(($this->draw)($prefix, $length));
                if (! isset($unique[$code])) {
                    $candidates[$code] = true;
                }
            }
            foreach (array_diff(array_keys($candidates), $this->codes->existingCodes(array_map(strval(...), array_keys($candidates)))) as $code) {
                $unique[(string) $code] = true;
            }
        }

        $issued = [];
        foreach (array_keys($unique) as $code) {
            $issued[] = $discountCode = $series->newCode((string) $code);
            $this->codes->add($discountCode);
        }

        return $issued;
    }
}
