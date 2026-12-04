<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * When a form accepts submissions: a capacity, a closing moment and the message shown once it is closed.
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
    ) {
        $this->maxRegistrations = self::capacity($maxRegistrations);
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

    private static function capacity(?int $maxRegistrations): ?int
    {
        if ($maxRegistrations !== null && $maxRegistrations < 1) {
            throw new \InvalidArgumentException('The maximum number of registrations must be at least 1, or empty for no limit.');
        }

        return $maxRegistrations;
    }
}
