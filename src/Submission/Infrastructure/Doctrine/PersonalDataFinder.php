<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Finds every submission, over all forms, that has an e-mail address as an answer, also inside repeated rows.
 *
 * @internal
 */
final readonly class PersonalDataFinder
{
    public function __construct(
        private WizardSubmissionRepository $submissions,
        private EntityManagerInterface $em,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    /**
     * @return list<WizardSubmissionInterface>
     */
    public function withEmail(string $email): array
    {
        $email = mb_strtolower(trim($email));
        $found = [];
        foreach ($this->submissions->iterateCreatedBefore($this->clock->now()->modify('+1 day')) as $submission) {
            if (self::contains($submission->getData(), $email)) {
                $found[] = $submission;
            } else {
                // Keeps memory flat over all submissions.
                $this->em->detach($submission);
            }
        }

        return $found;
    }

    private static function contains(mixed $data, string $email): bool
    {
        if (\is_string($data)) {
            return mb_strtolower(trim($data)) === $email;
        }

        return \is_array($data) && array_any($data, static fn (mixed $value): bool => self::contains($value, $email));
    }
}
