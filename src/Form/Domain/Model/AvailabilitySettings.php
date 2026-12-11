<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * When a form accepts submissions: a capacity, what one place is, a closing moment and the message shown once it is
 * closed. A place is one registration, or one row of the repeatable group the form names.
 *
 * @internal
 */
#[ORM\Embeddable]
final class AvailabilitySettings
{
    #[ORM\Column(name: 'max_registrations', type: 'integer', nullable: true)]
    private ?int $maxRegistrations;

    public function __construct(
        ?int $maxRegistrations = null,
        #[ORM\Column(name: 'open_until', type: 'datetime_immutable', nullable: true)]
        private ?\DateTimeImmutable $openUntil = null,
        #[ORM\Column(name: 'closed_message', type: 'text', nullable: true)]
        private ?string $closedMessage = null,
        #[ORM\Column(name: 'place_per_row_of', type: 'string', length: 255, nullable: true)]
        private ?string $placePerRowOf = null,
    ) {
        $this->maxRegistrations = self::capacity($maxRegistrations);
        $this->placePerRowOf = self::group($placePerRowOf);
    }

    public function getMaxRegistrations(): ?int
    {
        return $this->maxRegistrations;
    }

    public function getOpenUntil(): ?\DateTimeImmutable
    {
        return $this->openUntil;
    }

    public function getClosedMessage(): ?string
    {
        return $this->closedMessage;
    }

    /**
     * The name of the repeatable group whose every row takes a place, or null when a registration takes one.
     */
    public function getPlacePerRowOf(): ?string
    {
        return $this->placePerRowOf;
    }

    public function withMaxRegistrations(?int $maxRegistrations): self
    {
        $clone = clone $this;
        $clone->maxRegistrations = self::capacity($maxRegistrations);

        return $clone;
    }

    public function withOpenUntil(?\DateTimeImmutable $openUntil): self
    {
        $clone = clone $this;
        $clone->openUntil = $openUntil;

        return $clone;
    }

    public function withClosedMessage(?string $closedMessage): self
    {
        $clone = clone $this;
        $clone->closedMessage = $closedMessage;

        return $clone;
    }

    public function withPlacePerRowOf(?string $group): self
    {
        $clone = clone $this;
        $clone->placePerRowOf = self::group($group);

        return $clone;
    }

    private static function group(?string $group): ?string
    {
        return $group === null || trim($group) === '' ? null : $group;
    }

    private static function capacity(?int $maxRegistrations): ?int
    {
        if ($maxRegistrations !== null && $maxRegistrations < 1) {
            throw new \InvalidArgumentException('The maximum number of registrations must be at least 1, or empty for no limit.');
        }

        return $maxRegistrations;
    }
}
