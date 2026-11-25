<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Submission;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityCounterInterface;

final class InMemoryCapacityCounter implements CapacityCounterInterface
{
    public ?\DateTimeImmutable $reservedSince = null;

    public ?string $excluded = null;

    public int $exclusiveRuns = 0;

    /**
     * @param list<array<string, mixed>> $answers answers of the submissions holding a place
     */
    public function __construct(
        private readonly array $answers = [],
    ) {
    }

    #[\Override]
    public function countTaken(string $formUuid, \DateTimeImmutable $reservedSince, ?string $excludeSubmission = null): int
    {
        $this->reservedSince = $reservedSince;
        $this->excluded = $excludeSubmission;

        return \count($this->answers);
    }

    #[\Override]
    public function takenAnswers(string $formUuid, \DateTimeImmutable $reservedSince, ?string $excludeSubmission = null): iterable
    {
        $this->reservedSince = $reservedSince;
        $this->excluded = $excludeSubmission;

        return $this->answers;
    }

    #[\Override]
    public function exclusively(WizardFormInterface $form, callable $operation): mixed
    {
        ++$this->exclusiveRuns;

        return $operation();
    }
}
