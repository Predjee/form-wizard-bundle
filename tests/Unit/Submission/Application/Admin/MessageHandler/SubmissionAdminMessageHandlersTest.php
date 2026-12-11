<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Application\Admin\MessageHandler;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Submission\Application\Admin\Message\ModifySubmissionMessage;
use Yiggle\Hive\Submission\Application\Admin\Message\RemoveSubmissionMessage;
use Yiggle\Hive\Submission\Application\Admin\MessageHandler\ModifySubmissionMessageHandler;
use Yiggle\Hive\Submission\Application\Admin\MessageHandler\RemoveSubmissionMessageHandler;
use Yiggle\Hive\Submission\Application\Admin\SubmissionActivity;
use Yiggle\Hive\Submission\Application\Admin\SubmissionActivityLogInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionActivityType;
use Yiggle\Hive\Submission\Application\Admin\SubmissionNotFound;
use Yiggle\Hive\Submission\Domain\Model\FollowUpIsOff;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

#[CoversClass(ModifySubmissionMessageHandler::class)]
#[CoversClass(RemoveSubmissionMessageHandler::class)]
final class SubmissionAdminMessageHandlersTest extends TestCase
{
    /**
     * @var SubmissionActivityLogInterface&object{recorded: list<SubmissionActivity>}
     */
    private object $log;

    public function testModifyMarksHandledAndKeepsTheFirstHandledTime(): void
    {
        $clock = new MockClock('2026-12-01 10:00:00');
        $submission = $this->submission(followUp: true);
        $handler = new ModifySubmissionMessageHandler($this->repository($submission), $this->activityLog(), $clock);

        self::assertSame($submission, $handler(new ModifySubmissionMessage('sub', true, null)));
        $clock->modify('+1 hour');
        $handler(new ModifySubmissionMessage('sub', true, null));

        self::assertEquals(new \DateTimeImmutable('2026-12-01 10:00:00'), $submission->getHandledAt());

        $handler(new ModifySubmissionMessage('sub', false, null));
        self::assertNull($submission->getHandledAt());
    }

    public function testModifyTrimsAndCapsTheNote(): void
    {
        $submission = $this->submission();
        $handler = new ModifySubmissionMessageHandler($this->repository($submission), $this->activityLog(), new MockClock());

        $handler(new ModifySubmissionMessage('sub', null, '  ' . str_repeat('é', 10_005) . '  '));
        self::assertSame(10_000, mb_strlen((string) $submission->getInternalNote()));

        $handler(new ModifySubmissionMessage('sub', null, '   '));
        self::assertNull($submission->getInternalNote());
    }

    public function testModifyRejectsTheHandledFlagOfAFormWithoutFollowUp(): void
    {
        $handler = new ModifySubmissionMessageHandler($this->repository($this->submission()), $this->activityLog(), new MockClock());

        $this->expectException(FollowUpIsOff::class);

        $handler(new ModifySubmissionMessage('sub', false, null));
    }

    public function testModifyRecordsActivityWithTheFormTitle(): void
    {
        $handler = new ModifySubmissionMessageHandler($this->repository($this->submission(followUp: true)), $this->activityLog(), new MockClock());

        $handler(new ModifySubmissionMessage('sub', true, 'Called back'));

        self::assertCount(1, $this->recorded());
        self::assertSame(SubmissionActivityType::Modified, $this->recorded()[0]->type);
        self::assertSame('sub', $this->recorded()[0]->submissionUuid);
        self::assertSame('Walk', $this->recorded()[0]->formTitle);
    }

    public function testModifyUnknownSubmissionThrows(): void
    {
        $handler = new ModifySubmissionMessageHandler($this->repository(null), $this->activityLog(), new MockClock());

        $this->expectException(SubmissionNotFound::class);
        $handler(new ModifySubmissionMessage('missing', true, null));
    }

    public function testRemoveRegistersTheRemovalAndRecordsActivity(): void
    {
        $submission = $this->submission();
        $repository = $this->createMock(SubmissionRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn($submission);
        $repository->expects(self::once())->method('remove')->with($submission);

        new RemoveSubmissionMessageHandler($repository, $this->activityLog())(new RemoveSubmissionMessage('sub'));

        self::assertCount(1, $this->recorded());
        self::assertSame(SubmissionActivityType::Removed, $this->recorded()[0]->type);
    }

    public function testRemoveUnknownSubmissionThrows(): void
    {
        $handler = new RemoveSubmissionMessageHandler($this->repository(null), $this->activityLog());

        $this->expectException(SubmissionNotFound::class);
        $handler(new RemoveSubmissionMessage('missing'));
    }

    private function submission(bool $followUp = false): Submission
    {
        $form = new Form('walk');
        $form->rename('Walk')->followUpSubmissions($followUp);
        $submission = new Submission($form, 'sub');

        return $submission;
    }

    private function repository(?SubmissionInterface $submission): SubmissionRepositoryInterface
    {
        $repository = $this->createStub(SubmissionRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn($submission);

        return $repository;
    }

    private function activityLog(): SubmissionActivityLogInterface
    {
        return $this->log = new class() implements SubmissionActivityLogInterface {
            /**
             * @var list<SubmissionActivity>
             */
            public array $recorded = [];

            public function record(SubmissionActivity $activity): void
            {
                $this->recorded[] = $activity;
            }
        };
    }

    /**
     * @return list<SubmissionActivity>
     */
    private function recorded(): array
    {
        return $this->log->recorded;
    }
}
