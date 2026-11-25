<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Capacity;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * Counts the places a form has given out: completed submissions plus open payments started after a moment.
 *
 * @internal
 */
interface CapacityCounterInterface
{
    public function countTaken(string $formUuid, \DateTimeImmutable $reservedSince, ?string $excludeSubmission = null): int;

    /**
     * Answers of the submissions that hold a place, to count places per option.
     *
     * @return iterable<array<string, mixed>>
     */
    public function takenAnswers(string $formUuid, \DateTimeImmutable $reservedSince, ?string $excludeSubmission = null): iterable;

    /**
     * Runs the operation while no other request can take a place on the same form.
     *
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function exclusively(WizardFormInterface $form, callable $operation): mixed;
}
