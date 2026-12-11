<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Availability;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Submission\Domain\Model\ItemReference;

/**
 * How many places or units of an item are left, and who holds them. The bundle's own implementation covers forms
 * with a maximum and options with places (`form:` references); implement this interface for stock kept elsewhere.
 *
 * Reservations are only made for a stored submission, inside the transaction that places it or starts its payment,
 * never while a visitor is looking. A hold lasts until the given moment unless it is confirmed; a released item is
 * free for someone else.
 *
 * @api
 */
#[AutoconfigureTag(self::TAG)]
interface AvailabilityInterface
{
    public const string TAG = 'yiggle_hive.availability';

    public function supports(ItemReference $item): bool;

    /**
     * Units left for new reservations, or null when the item has no limit.
     */
    public function left(ItemReference $item): ?int;

    /**
     * Holds units for the submission until the moment. Called again for the same submission and item, for a new
     * payment attempt, it renews the hold.
     *
     * @throws ItemUnavailable when fewer units are left
     */
    public function reserve(ItemReference $item, int $quantity, string $submissionUuid, \DateTimeImmutable $until): void;

    /**
     * The submission was paid or needed no payment: its units stay taken without expiring. A payment that completes
     * after the hold lapsed takes its units back even when none are left; tell the organisation about the overbooking
     * the way your stock is kept.
     */
    public function confirm(string $submissionUuid): void;

    /**
     * Gives the submission's units back: its payment failed, expired or was cancelled, or its order was refunded.
     */
    public function release(string $submissionUuid): void;
}
