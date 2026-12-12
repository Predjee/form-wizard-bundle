<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\FollowUpIsOff;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

final class SubmissionTest extends TestCase
{
    public function testAnOpenSubmissionTakesAnswersPriceAndReturnPage(): void
    {
        $submission = new Submission(new Form('form'), 'submission');
        $submission->recordAnswers([
            'step' => [
                'name' => 'Ann',
            ],
        ], SearchText::none(), AnswerKeys::none());
        $submission->price(1250, 'eur');
        $submission->returnTo('');

        self::assertSame(SubmissionStatus::Submitted, $submission->getStatus());
        self::assertSame(1250, $submission->getTotalAmountMinor());
        self::assertSame('EUR', $submission->getCurrency());
        self::assertNull($submission->getReturnUrl());
    }

    public function testACompletedSubmissionKeepsItsAnswers(): void
    {
        $submission = new Submission(new Form('form'));
        $submission->complete();

        $this->expectException(\DomainException::class);
        $submission->recordAnswers([], SearchText::none(), AnswerKeys::none());
    }

    public function testACompletedSubmissionKeepsItsPrice(): void
    {
        $submission = new Submission(new Form('form'));
        $submission->complete();

        $this->expectException(\DomainException::class);
        $submission->price(100, 'EUR');
    }

    public function testACompletedSubmissionCannotAwaitPaymentAgain(): void
    {
        $submission = new Submission(new Form('form'));
        $submission->awaitPayment();
        $submission->complete();

        $this->expectException(\DomainException::class);
        $submission->awaitPayment();
    }

    public function testACompletedRegistrationCanBeCancelledAndKeepsItsRecord(): void
    {
        $submission = new Submission(new Form('form'));
        $submission->recordAnswers([
            'step' => [
                'name' => 'Ann',
            ],
        ], SearchText::none(), AnswerKeys::none());
        $submission->complete();
        $completedAt = $submission->getCompletedAt();

        $submission->cancel();

        self::assertSame(SubmissionStatus::Cancelled, $submission->getStatus());
        self::assertSame($completedAt, $submission->getCompletedAt());
        self::assertSame([
            'step' => [
                'name' => 'Ann',
            ],
        ], $submission->getData());
    }

    public function testARegistrationAwaitingPaymentCanBeCancelledAndNoLongerCompletes(): void
    {
        $submission = new Submission(new Form('form'));
        $submission->awaitPayment();
        $submission->cancel();

        $this->expectException(\DomainException::class);
        $submission->complete();
    }

    public function testACancelledRegistrationIsNotCancelledTwice(): void
    {
        $submission = new Submission(new Form('form'));
        $submission->cancel();

        $this->expectException(\DomainException::class);
        $submission->cancel();
    }

    public function testACancelledRegistrationKeepsItsAnswers(): void
    {
        $submission = new Submission(new Form('form'));
        $submission->cancel();

        $this->expectException(\DomainException::class);
        $submission->recordAnswers([], SearchText::none(), AnswerKeys::none());
    }

    public function testAPriceIsNeverNegative(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Submission(new Form('form'))->price(-1, 'EUR');
    }

    public function testOnlyAFormThatFollowsUpHasHandledSubmissions(): void
    {
        $submission = new Submission(new Form('form'));

        $this->expectException(FollowUpIsOff::class);

        $submission->markHandled(new \DateTimeImmutable('2026-01-01 10:00'));
    }

    public function testHandlingKeepsTheFirstMomentAndAnonymisingErasesThePerson(): void
    {
        $submission = new Submission(new Form('form')->followUpSubmissions(true));
        $submission->recordAnswers([
            'step' => [
                'name' => 'Ann',
            ],
        ], SearchText::none(), AnswerKeys::none());
        $submission->returnTo('https://example.test/form');
        $submission->complete();
        $submission->markHandled(new \DateTimeImmutable('2026-01-01 10:00'));
        $submission->markHandled(new \DateTimeImmutable('2026-01-02 10:00'));
        $submission->writeNote('Called back');

        self::assertEquals(new \DateTimeImmutable('2026-01-01 10:00'), $submission->getHandledAt());

        $submission->anonymize();

        self::assertSame([], $submission->getData());
        self::assertNull($submission->getReturnUrl());
        self::assertNull($submission->getInternalNote());
        self::assertSame(SubmissionStatus::Completed, $submission->getStatus());
    }

    public function testAnswersAreFoundByTheirTextUntilTheyAreErased(): void
    {
        $submission = new Submission(new Form('form'));
        $submission->recordAnswers([], SearchText::of('Daniëlle  JANSEN'), AnswerKeys::none());

        self::assertSame(mb_strtolower($submission->getReference()) . ' daniëlle jansen', $submission->getSearchText());

        $submission->anonymize();

        self::assertSame(mb_strtolower($submission->getReference()), $submission->getSearchText());
    }
}
