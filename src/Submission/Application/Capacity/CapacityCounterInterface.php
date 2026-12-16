<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Capacity;

use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * Completed submissions plus open payments started after a moment. How many places each takes is {@see
 * \Yiggle\Hive\Submission\Domain\Model\FormCapacities}' concern.
 *
 * @internal
 */
interface CapacityCounterInterface
{
    public function countRegistrations(string $formUuid, \DateTimeImmutable $reservedSince, ?string $excludeSubmission = null): int;

    /**
     * @return iterable<array<string, mixed>>
     */
    public function takenAnswers(string $formUuid, \DateTimeImmutable $reservedSince, ?string $excludeSubmission = null): iterable;

    /**
     * No other request can take a place on the same form meanwhile.
     *
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function exclusively(FormInterface $form, callable $operation): mixed;
}
