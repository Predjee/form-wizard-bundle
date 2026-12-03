<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\Application\Admin\MessageHandler;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Application\Admin\Message\ModifySubmissionMessage;
use Yiggle\FormWizardBundle\Submission\Application\Admin\Message\RemoveSubmissionMessage;
use Yiggle\FormWizardBundle\Submission\Application\Admin\MessageHandler\ModifySubmissionMessageHandler;
use Yiggle\FormWizardBundle\Submission\Application\Admin\MessageHandler\RemoveSubmissionMessageHandler;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionActivity;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionActivityLogInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionActivityType;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionNotFound;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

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
        $submission = $this->submission();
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

        $handler(new ModifySubmissionMessage('sub', false, '  ' . str_repeat('é', 10_005) . '  '));
        self::assertSame(10_000, mb_strlen((string) $submission->getInternalNote()));

        $handler(new ModifySubmissionMessage('sub', false, '   '));
        self::assertNull($submission->getInternalNote());
    }

    public function testModifyRecordsActivityWithTheFormTitle(): void
    {
        $handler = new ModifySubmissionMessageHandler($this->repository($this->submission()), $this->activityLog(), new MockClock());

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
        $repository = $this->createMock(WizardSubmissionRepositoryInterface::class);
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

    private function submission(): WizardSubmission
    {
        $form = new WizardForm('walk');
        $form->setTitle('Walk');
        $submission = new WizardSubmission('sub');
        $submission->setForm($form);

        return $submission;
    }

    private function repository(?WizardSubmissionInterface $submission): WizardSubmissionRepositoryInterface
    {
        $repository = $this->createStub(WizardSubmissionRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn($submission);

        return $repository;
    }

    private function activityLog(): SubmissionActivityLogInterface
    {
        $log = $this->log = new class() implements SubmissionActivityLogInterface {
            /**
             * @var list<SubmissionActivity>
             */
            public array $recorded = [];

            public function record(SubmissionActivity $activity): void
            {
                $this->recorded[] = $activity;
            }
        };

        return $log;
    }

    /**
     * @return list<SubmissionActivity>
     */
    private function recorded(): array
    {
        return $this->log->recorded;
    }
}
