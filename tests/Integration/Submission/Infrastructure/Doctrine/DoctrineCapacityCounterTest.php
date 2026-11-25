<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Submission\Infrastructure\Doctrine;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine\DoctrineCapacityCounter;
use Yiggle\FormWizardBundle\Tests\Integration\IntegrationTestCase;

final class DoctrineCapacityCounterTest extends IntegrationTestCase
{
    private DoctrineCapacityCounter $counter;

    private WizardForm $form;

    private \DateTimeImmutable $since;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->counter = new DoctrineCapacityCounter($this->em);
        $this->since = new \DateTimeImmutable('-30 minutes');

        $this->form = new WizardForm('form');
        $this->form->setTitle('Form');
        $other = new WizardForm('other');
        $other->setTitle('Other');
        $this->em->persist($this->form);
        $this->em->persist($other);

        $this->submission('completed-old', SubmissionStatus::Completed, new \DateTimeImmutable('-2 days'), PaymentStatus::Completed);
        $this->submission('open-recent', SubmissionStatus::AwaitingPayment, new \DateTimeImmutable('-10 minutes'));
        $this->submission('pending-no-payment', SubmissionStatus::AwaitingPayment, null);
        $this->submission('open-stale', SubmissionStatus::AwaitingPayment, new \DateTimeImmutable('-31 minutes'));
        $this->submission('cancelled', SubmissionStatus::Cancelled, new \DateTimeImmutable('-1 minute'), PaymentStatus::Cancelled);
        $this->submission('submitted', SubmissionStatus::Submitted, null);
        $this->submission('other-form', SubmissionStatus::Completed, null, form: $other);

        $this->em->flush();
        $this->em->clear();
    }

    public function testCountsCompletedAndRecentlyOpenedSubmissionsOfTheForm(): void
    {
        self::assertSame(3, $this->counter->countTaken('form', $this->since));
    }

    public function testCreationTimeHoldsThePlaceWhenNoPaymentStarted(): void
    {
        // In a window starting after every creation and payment start, only the completed submission holds a place.
        self::assertSame(1, $this->counter->countTaken('form', new \DateTimeImmutable('+1 minute')));
    }

    public function testExcludedSubmissionDoesNotCount(): void
    {
        self::assertSame(2, $this->counter->countTaken('form', $this->since, 'open-recent'));
    }

    public function testTakenAnswersAreThoseOfTheCountedSubmissions(): void
    {
        $answers = iterator_to_array($this->counter->takenAnswers('form', $this->since, 'pending-no-payment'), false);

        usort($answers, static fn (array $a, array $b): int => strcmp((string) $a['step']['id'], (string) $b['step']['id']));
        self::assertSame([
            [
                'step' => [
                    'id' => 'completed-old',
                ],
            ],
            [
                'step' => [
                    'id' => 'open-recent',
                ],
            ],
        ], $answers);
    }

    public function testExclusivelyRunsInsideATransactionAndReturnsTheResult(): void
    {
        $form = $this->em->find(WizardForm::class, 'form');
        self::assertNotNull($form);

        $result = $this->counter->exclusively($form, fn (): bool => $this->em->getConnection()->isTransactionActive());

        self::assertTrue($result);
        self::assertFalse($this->em->getConnection()->isTransactionActive());
    }

    private function submission(string $uuid, SubmissionStatus $status, ?\DateTimeImmutable $paymentStartedAt, PaymentStatus $paymentStatus = PaymentStatus::Open, ?WizardForm $form = null): void
    {
        $submission = new WizardSubmission($uuid)
            ->setForm($form ?? $this->form)
            ->setData([
                'step' => [
                    'id' => $uuid,
                ],
            ])
            ->setStatus($status);
        if ($paymentStartedAt !== null) {
            $payment = new SubmissionPayment($submission, 1000, 'EUR', 'test')->markStarted($paymentStartedAt);
            $payment->transitionTo($paymentStatus);
            $this->em->persist($payment);
            $submission->startHold($paymentStartedAt);
        }
        $this->em->persist($submission);
    }
}
