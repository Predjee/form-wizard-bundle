<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;

/**
 * @internal Filters of the submissions list in the Sulu admin.
 */
final readonly class SubmissionListFilter
{
    /**
     * @param list<SubmissionStatus> $statuses
     * @param list<string>|null $uuids only these submissions; null does not restrict
     */
    public function __construct(
        public array $statuses = [],
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $until = null,
        public ?bool $handled = null,
        public ?array $uuids = null,
    ) {
    }

    public function matchesNothing(): bool
    {
        return $this->uuids === [];
    }

    /**
     * Sulu sends `filter[status]=a,b`, `filter[createdAt][from|to]=Y-m-d` and `filter[handled]=true|false`.
     *
     * @param array<string, mixed> $filter
     */
    public static function fromQuery(array $filter): self
    {
        $statuses = [];
        if (\is_string($filter['status'] ?? null)) {
            foreach (explode(',', $filter['status']) as $value) {
                $status = SubmissionStatus::tryFrom(trim($value));
                if ($status !== null) {
                    $statuses[] = $status;
                }
            }
        }

        $period = \is_array($filter['createdAt'] ?? null) ? $filter['createdAt'] : [];
        $handled = $filter['handled'] ?? null;

        return new self(
            $statuses,
            self::day($period['from'] ?? null),
            self::day($period['to'] ?? null)?->modify('+1 day'),
            match (true) {
                $handled === true, $handled === 'true', $handled === '1' => true,
                $handled === false, $handled === 'false', $handled === '0' => false,
                default => null,
            },
        );
    }

    private static function day(mixed $value): ?\DateTimeImmutable
    {
        if (! \is_string($value) || $value === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable(substr($value, 0, 10) . ' 00:00:00');
        } catch (\Exception) {
            return null;
        }
    }
}
