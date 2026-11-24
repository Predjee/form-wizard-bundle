<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration;

use Yiggle\FormWizardBundle\Domain\Entity\WizardForm;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;
use Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\DoctrineCapacityCounter;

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

        $this->submission('completed-old', PaymentStatus::Completed, new \DateTimeImmutable('-2 days'));
        $this->submission('open-recent', PaymentStatus::Open, new \DateTimeImmutable('-10 minutes'));
        $this->submission('pending-no-payment', PaymentStatus::Pending, null);
        $this->submission('open-stale', PaymentStatus::Open, new \DateTimeImmutable('-31 minutes'));
        $this->submission('failed', PaymentStatus::Failed, new \DateTimeImmutable('-1 minute'));
        $this->submission('expired', PaymentStatus::Expired, new \DateTimeImmutable('-1 minute'));
        $this->submission('other-form', PaymentStatus::Completed, null, $other);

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

    private function submission(string $uuid, PaymentStatus $status, ?\DateTimeImmutable $paymentStartedAt, ?WizardForm $form = null): void
    {
        $this->em->persist(new WizardSubmission($uuid)
            ->setForm($form ?? $this->form)
            ->setData([
                'step' => [
                    'id' => $uuid,
                ],
            ])
            ->setStatus($status)
            ->setPaymentStartedAt($paymentStartedAt));
    }
}
