<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\UserInterface\Discount;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountType;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * How the admin shows a discount and where a single-use code was used.
 *
 * @internal
 */
final readonly class DiscountCodeUsage
{
    public function __construct(
        private WizardSubmissionRepositoryInterface $submissions,
    ) {
    }

    public static function discountLabel(DiscountType $type, int $value): string
    {
        return $type === DiscountType::Percentage ? $value . '%' : '€ ' . number_format($value / 100, 2, ',', '.');
    }

    /**
     * The form and moment of the submission the code was used on, or null while unused or when it was deleted.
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
