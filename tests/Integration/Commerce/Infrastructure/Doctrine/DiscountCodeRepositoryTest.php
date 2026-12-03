<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Commerce\Infrastructure\Doctrine;

use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\DiscountCodeRepository;
use Yiggle\FormWizardBundle\Tests\Integration\IntegrationTestCase;

final class DiscountCodeRepositoryTest extends IntegrationTestCase
{
    private DiscountCodeRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $registry = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);
        $this->repository = new DiscountCodeRepository($registry);
    }

    public function testFindsCodesCaseInsensitively(): void
    {
        $this->store(new DiscountCode()->setCode('SPRING'));

        self::assertSame('SPRING', $this->repository->findByCode(' spring ')?->getCode());
        self::assertNull($this->repository->findByCode('   '));
        self::assertNull($this->repository->findByCode('AUTUMN'));
    }

    public function testRecordUseStopsAtTheMaximum(): void
    {
        $this->store(new DiscountCode()->setCode('ONCE')->setMaxUses(1));

        self::assertTrue($this->repository->recordUse('once', 'submission-1'));
        // The second payment for the last use finds no row left to update.
        self::assertFalse($this->repository->recordUse('ONCE', 'submission-2'));
        self::assertSame(1, $this->uses('ONCE'));
    }

    public function testRecordUseWithoutMaximumKeepsCounting(): void
    {
        $this->store(new DiscountCode()->setCode('OPEN'));

        for ($i = 0; $i < 3; ++$i) {
            self::assertTrue($this->repository->recordUse('OPEN', 'submission'));
        }
        self::assertSame(3, $this->uses('OPEN'));
    }

    public function testRecordUseOfUnknownCodeFails(): void
    {
        self::assertFalse($this->repository->recordUse('NOPE', 'submission'));
    }

    public function testRecordUseRemembersTheSubmissionAndEndsTheHold(): void
    {
        $this->store(new DiscountCode()->setCode('ONCE')->setMaxUses(1));
        $this->repository->hold('ONCE', 'visitor-a', new \DateTimeImmutable('+30 minutes'), new \DateTimeImmutable());

        self::assertTrue($this->repository->recordUse('ONCE', 'submission-1'));

        $this->em->clear();
        $code = $this->repository->findByCode('ONCE');
        self::assertSame('submission-1', $code?->getUsedBy());
        self::assertNull($code->getHeldBy());
    }

    public function testOnlyOneOfTwoVisitorsHoldsASingleUseCode(): void
    {
        $this->store(new DiscountCode()->setCode('ONCE')->setMaxUses(1));
        $now = new \DateTimeImmutable('2026-06-01 12:00:00');
        $until = $now->modify('+30 minutes');

        self::assertTrue($this->repository->hold('ONCE', 'visitor-a', $until, $now));
        self::assertFalse($this->repository->hold('ONCE', 'visitor-b', $until, $now));
        // The holder submitting again extends their own hold.
        self::assertTrue($this->repository->hold('ONCE', 'visitor-a', $until, $now));

        $this->em->clear();
        $code = $this->repository->findByCode('ONCE');
        self::assertNotNull($code);
        self::assertFalse($code->isUsableFor('form', $now, 'visitor-b'));
        self::assertTrue($code->isUsableFor('form', $now, 'visitor-a'));
    }

    public function testReleasedOrExpiredHoldFreesTheCode(): void
    {
        $this->store(new DiscountCode()->setCode('ONCE')->setMaxUses(1));
        $now = new \DateTimeImmutable('2026-06-01 12:00:00');
        $this->repository->hold('ONCE', 'visitor-a', $now->modify('+30 minutes'), $now);

        $this->repository->release('ONCE', 'visitor-b');
        self::assertFalse($this->repository->hold('ONCE', 'visitor-b', $now->modify('+30 minutes'), $now), 'Only the holder releases.');

        $this->repository->release('ONCE', 'visitor-a');
        self::assertTrue($this->repository->hold('ONCE', 'visitor-b', $now->modify('+30 minutes'), $now));

        $later = $now->modify('+31 minutes');
        self::assertTrue($this->repository->hold('ONCE', 'visitor-c', $later->modify('+30 minutes'), $later));
    }

    public function testUsedCodeCannotBeHeld(): void
    {
        $this->store(new DiscountCode()->setCode('ONCE')->setMaxUses(1));
        $this->repository->recordUse('ONCE', 'submission-1');

        self::assertFalse($this->repository->hold('ONCE', 'visitor-a', new \DateTimeImmutable('+30 minutes'), new \DateTimeImmutable()));
    }

    public function testExistingCodesAreFound(): void
    {
        $this->store(new DiscountCode()->setCode('SPRING'));

        self::assertSame(['SPRING'], $this->repository->existingCodes(['AUTUMN', 'SPRING']));
        self::assertSame([], $this->repository->existingCodes([]));
    }

    private function store(DiscountCode $code): void
    {
        $this->em->persist($code);
        $this->em->flush();
        $this->em->clear();
    }

    private function uses(string $code): int
    {
        $this->em->clear();

        return (int) $this->repository->findByCode($code)?->getUses();
    }
}
