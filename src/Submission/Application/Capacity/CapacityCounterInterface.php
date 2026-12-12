<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Capacity;

use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * Finds the registrations that hold places on a form: completed submissions plus open payments started after a
 * moment. How many places each one takes is {@see \Yiggle\Hive\Submission\Domain\Model\FormCapacities}' concern.
 *
 * @internal
 */
interface CapacityCounterInterface
{
    public function countRegistrations(string $formUuid, \DateTimeImmutable $reservedSince, ?string $excludeSubmission = null): int;

    /**
     * Answers of the submissions that hold a place, to count the places they take.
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
    public function exclusively(FormInterface $form, callable $operation): mixed;
}
