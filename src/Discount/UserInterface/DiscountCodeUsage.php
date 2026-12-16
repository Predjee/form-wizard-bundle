<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\UserInterface;

use Yiggle\Hive\Discount\Domain\Model\DiscountCode;
use Yiggle\Hive\Discount\Domain\Model\DiscountType;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

/**
 * @internal
 */
final readonly class DiscountCodeUsage
{
    public function __construct(
        private SubmissionRepositoryInterface $submissions,
    ) {
    }

    public static function discountLabel(DiscountType $type, int $value): string
    {
        return $type === DiscountType::Percentage ? $value . '%' : '€ ' . number_format($value / 100, 2, ',', '.');
    }

    /**
     * Null while unused or when the submission was deleted.
     *
     * @return array{label: string, form: string, at: \DateTimeImmutable}|null
     */
    public function usedOn(DiscountCode $code): ?array
    {
        $uuid = $code->getUsedBy();
        $submission = $uuid !== null ? $this->submissions->findByUuid($uuid) : null;
        if ($submission === null) {
            return null;
        }

        return [
            'label' => \sprintf('%s, %s', $submission->getForm()->getTitle(), $submission->getCreatedAt()->format('d-m-Y H:i')),
            'form' => $submission->getForm()->getUuid(),
            'at' => $submission->getCreatedAt(),
        ];
    }
}
