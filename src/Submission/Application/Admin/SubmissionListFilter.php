<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Model\FollowUpIsOff;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

/**
 * @internal Filters of the submissions list in the Sulu admin.
 */
final readonly class SubmissionListFilter
{
    /**
     * @param list<SubmissionStatus> $statuses
     * @param list<string>|null $uuids only these submissions; null does not restrict
     * @param array<string, non-empty-list<string>> $answers per question one of these values; every question must match
     * @param list<string> $stillToDo submissions that count as not handled, whatever their handled mark
     */
    public function __construct(
        public array $statuses = [],
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $until = null,
        public ?bool $handled = null,
        public ?array $uuids = null,
        public array $answers = [],
        public array $stillToDo = [],
    ) {
    }

    public static function nothing(): self
    {
        return new self(uuids: []);
    }

    public function matchesNothing(): bool
    {
        return $this->uuids === [];
    }

    /**
     * Only what both filters let through, e.g. a view of the inbox narrowed by the editor's filters.
     */
    public function and(self $other): self
    {
        $statuses = match (true) {
            $this->statuses === [] => $other->statuses,
            $other->statuses === [] => $this->statuses,
            default => array_values(array_filter($this->statuses, static fn (SubmissionStatus $status): bool => \in_array($status, $other->statuses, true))),
        };
        $answers = $this->answers;
        foreach ($other->answers as $question => $values) {
            $answers[$question] = isset($answers[$question]) ? array_values(array_intersect($answers[$question], $values)) : $values;
        }
        $conflicting = ($this->statuses !== [] && $other->statuses !== [] && $statuses === [])
            || ($this->handled !== null && $other->handled !== null && $this->handled !== $other->handled)
            || \in_array([], $answers, true);
        if ($conflicting) {
            return self::nothing();
        }

        return new self(
            $statuses,
            self::later($this->from, $other->from),
            self::earlier($this->until, $other->until),
            $this->handled ?? $other->handled,
            $this->uuids === null || $other->uuids === null ? $this->uuids ?? $other->uuids : array_values(array_intersect($this->uuids, $other->uuids)),
            $answers,
            array_values(array_unique([...$this->stillToDo, ...$other->stillToDo])),
        );
    }

    /**
     * Sulu sends `filter[status]=a,b`, `filter[createdAt][from|to]=Y-m-d` and `filter[handled]=true|false`; only a
     * form that follows up its submissions knows the handled filter.
     *
     * @param array<string, mixed> $filter
     *
     * @throws FollowUpIsOff
     */
    public static function fromQuery(array $filter, FormInterface $form): self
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
        if ($handled !== null && ! $form->followsUpSubmissions()) {
            throw FollowUpIsOff::forForm($form->getUuid());
        }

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

    private static function later(?\DateTimeImmutable $one, ?\DateTimeImmutable $other): ?\DateTimeImmutable
    {
        return $one === null || $other === null ? $one ?? $other : max($one, $other);
    }

    private static function earlier(?\DateTimeImmutable $one, ?\DateTimeImmutable $other): ?\DateTimeImmutable
    {
        return $one === null || $other === null ? $one ?? $other : min($one, $other);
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
