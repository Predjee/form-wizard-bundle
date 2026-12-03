<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Mail;

use Symfony\Component\Clock\MockClock;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Doctrine\DoctrineSentMailLog;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Doctrine\DoctrineSentMailQuery;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

/**
 * The two-phase sent-mail log (FW-961): a claim is not a sent mail, and a claim a crashed worker left behind can be
 * taken over by exactly one retry.
 */
final class SentMailLogFunctionalTest extends FunctionalTestCase
{
    private const string TYPE = 'confirmation';

    private MockClock $clock;

    private WizardSubmission $submission;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new MockClock('2026-12-03 10:00:00');
        $form = new WizardForm('log-form');
        $this->submission = new WizardSubmission('log-submission');
        $this->submission->setForm($form);
        $this->em->persist($form);
        $this->em->persist($this->submission);
        $this->em->flush();
    }

    public function testAClaimShowsAsUnsentUntilItIsMarkedSent(): void
    {
        $log = $this->log();

        self::assertTrue($log->claim($this->submission, self::TYPE));
        self::assertSame([], $this->sent());

        $log->markSent($this->submission, self::TYPE);
        self::assertSame([self::TYPE], array_keys($this->sent()));
    }

    public function testARecentClaimBlocksOtherWorkers(): void
    {
        self::assertTrue($this->log()->claim($this->submission, self::TYPE));
        $this->clock->modify('+14 minutes');

        self::assertFalse($this->log()->claim($this->submission, self::TYPE));
    }

    public function testOneRetryTakesOverAClaimLeftBehindByACrash(): void
    {
        self::assertTrue($this->log()->claim($this->submission, self::TYPE));
        $this->clock->modify('+16 minutes');

        self::assertTrue($this->log()->claim($this->submission, self::TYPE));
        self::assertFalse($this->log()->claim($this->submission, self::TYPE));
    }

    public function testASentMailIsNeverClaimedAgainOrReleased(): void
    {
        $log = $this->log();
        $log->claim($this->submission, self::TYPE);
        $log->markSent($this->submission, self::TYPE);
        $this->clock->modify('+1 day');

        $log->release($this->submission, self::TYPE);

        self::assertFalse($log->claim($this->submission, self::TYPE));
        self::assertSame([self::TYPE], array_keys($this->sent()));
    }

    public function testAReleasedClaimCanBeClaimedRightAway(): void
    {
        $log = $this->log();
        $log->claim($this->submission, self::TYPE);

        $log->release($this->submission, self::TYPE);

        self::assertTrue($log->claim($this->submission, self::TYPE));
    }

    private function log(): DoctrineSentMailLog
    {
        return new DoctrineSentMailLog($this->em, $this->clock);
    }

    /**
     * @return array<string, \DateTimeImmutable>
     */
    private function sent(): array
    {
        return new DoctrineSentMailQuery($this->em)->sentFor($this->submission->getUuid());
    }
}
