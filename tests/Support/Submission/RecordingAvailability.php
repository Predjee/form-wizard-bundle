<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Submission;

use Yiggle\FormWizardBundle\Submission\Application\Availability\AvailabilityInterface;
use Yiggle\FormWizardBundle\Submission\Application\Availability\ItemUnavailable;
use Yiggle\FormWizardBundle\Submission\Domain\Model\ItemReference;

final class RecordingAvailability implements AvailabilityInterface
{
    /**
     * @var list<string>
     */
    public array $calls = [];

    public function __construct(
        private readonly string $prefix = 'form:',
        private readonly ?int $left = null,
    ) {
    }

    #[\Override]
    public function supports(ItemReference $item): bool
    {
        return str_starts_with($item->value, $this->prefix);
    }

    #[\Override]
    public function left(ItemReference $item): ?int
    {
        return $this->left;
    }

    #[\Override]
    public function reserve(ItemReference $item, int $quantity, string $submissionUuid, \DateTimeImmutable $until): void
    {
        if ($this->left !== null && $this->left < $quantity) {
            throw new ItemUnavailable($item, $quantity, $this->left);
        }
        $this->calls[] = \sprintf('reserve %s %d %s until %s', $item->value, $quantity, $submissionUuid, $until->format('H:i'));
    }

    #[\Override]
    public function confirm(string $submissionUuid): void
    {
        $this->calls[] = 'confirm ' . $submissionUuid;
    }

    #[\Override]
    public function release(string $submissionUuid): void
    {
        $this->calls[] = 'release ' . $submissionUuid;
    }
}
