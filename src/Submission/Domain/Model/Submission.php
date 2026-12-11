<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Shared\Domain\Money\Currency;

/**
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_submission')]
#[ORM\UniqueConstraint(name: 'hive_submission_reference', columns: ['reference'])]
final class Submission implements SubmissionInterface
{
    #[ORM\Id]
    #[ORM\Column(name: 'uuid', type: 'string', length: 36)]
    private string $uuid;

    #[ORM\Column(name: 'reference', type: 'string', length: SubmissionReference::LENGTH)]
    private string $reference;

    /**
     * @var array<string, mixed> $data
     */
    #[ORM\Column(name: 'data', type: 'json')]
    private array $data = [];

    #[ORM\ManyToOne(targetEntity: FormDefinitionRecord::class)]
    #[ORM\JoinColumn(name: 'definition_hash', referencedColumnName: 'hash', nullable: true, onDelete: 'RESTRICT')]
    private ?FormDefinitionRecord $definition = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'status', length: 20, enumType: SubmissionStatus::class)]
    private SubmissionStatus $status;

    #[ORM\Column(name: 'completed_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    #[ORM\Column(name: 'total_amount_cents', type: 'integer', nullable: true)]
    private ?int $totalAmountMinor = null;

    #[ORM\Column(name: 'currency', type: 'string', length: 3, options: [
        'default' => 'EUR',
    ])]
    private string $currency = 'EUR';

    #[ORM\Column(name: 'return_url', type: 'string', length: 2048, nullable: true)]
    private ?string $returnUrl = null;

    #[ORM\Column(name: 'hold_started_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $holdStartedAt = null;

    #[ORM\Column(name: 'handled_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $handledAt = null;

    #[ORM\Column(name: 'internal_note', type: 'text', nullable: true)]
    private ?string $internalNote = null;

    #[ORM\Column(name: 'search_text', type: 'text')]
    private string $searchText;

    #[ORM\Column(name: 'answer_keys', type: 'text')]
    private string $answerKeys;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Form::class)]
        #[ORM\JoinColumn(name: 'form_uuid', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
        private Form $form,
        ?string $uuid = null
    ) {
        $this->uuid = $uuid ?: Uuid::v7()->toRfc4122();
        $this->reference = SubmissionReference::generate()->value;
        $this->searchText = SearchText::of($this->reference)->value;
        $this->answerKeys = AnswerKeys::none()->value;
        $this->createdAt = new \DateTimeImmutable();
        $this->status = SubmissionStatus::Submitted;
    }

    /**
     * The bundle's Submission behind the interface it hands out; only the bundle implements the interface.
     */
    public static function of(SubmissionInterface $submission): self
    {
        return $submission instanceof self ? $submission : throw new \LogicException(\sprintf('Expected a %s, got %s.', self::class, $submission::class));
    }

    public function getUuid(): string
    {
        return $this->uuid;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getForm(): FormInterface
    {
        return $this->form;
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }

    /**
     * The answers by step, stored as the visitor gave them, with the text the inbox search finds them by and the
     * choices the inbox filters on; they no longer change once the submission is final.
     *
     * @param array<string, mixed> $data
     */
    public function recordAnswers(array $data, SearchText $searchText, AnswerKeys $answerKeys): void
    {
        $this->assertOpen();
        $this->data = $data;
        $this->searchText = SearchText::of($this->reference)->and($searchText)->value;
        $this->answerKeys = $answerKeys->value;
    }

    /**
     * The steps and questions the answers belong to; kept when the form changes later.
     */
    public function answeredAgainst(FormDefinitionRecord $definition): void
    {
        $this->assertOpen();
        if ($definition->getFormUuid() !== $this->form->getUuid()) {
            throw new \DomainException('A submission is answered against a definition of its own form.');
        }

        $this->definition = $definition;
    }

    public function getDefinition(): FormDefinition
    {
        return $this->definition?->definition() ?? FormDefinition::of($this->form);
    }

    public function isDefinitionReconstructed(): bool
    {
        return $this->definition?->isReconstructed() ?? false;
    }

    /**
     * The form with the steps and questions the person answered, for readers that walk a form; its settings are those
     * of the live form.
     */
    public function answeredForm(?FormInterface $live = null): FormInterface
    {
        $live ??= $this->form;

        return $this->definition?->definition()->asForm($live) ?? $live;
    }

    public function getSearchText(): string
    {
        return $this->searchText;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getStatus(): SubmissionStatus
    {
        return $this->status;
    }

    /**
     * Held until a payment completes it.
     */
    public function awaitPayment(): void
    {
        $this->transitionTo(SubmissionStatus::AwaitingPayment);
    }

    public function complete(): void
    {
        $this->transitionTo(SubmissionStatus::Completed);
        $this->completedAt ??= new \DateTimeImmutable();
    }

    /**
     * Withdraws the registration; the record and its answers stay.
     */
    public function cancel(): void
    {
        if (! $this->status->canBeCancelled()) {
            throw new \DomainException('The submission is already cancelled.');
        }

        $this->transitionTo(SubmissionStatus::Cancelled);
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function getTotalAmountMinor(): ?int
    {
        return $this->totalAmountMinor;
    }

    /**
     * What the answers cost, in minor units of the currency.
     */
    public function price(int $totalAmountMinor, string $currency): void
    {
        $this->assertOpen();
        if ($totalAmountMinor < 0) {
            throw new \InvalidArgumentException('A submission cannot cost less than nothing.');
        }

        $this->totalAmountMinor = $totalAmountMinor;
        $this->currency = strtoupper($currency);
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getTotalAmount(): ?string
    {
        if ($this->totalAmountMinor === null) {
            return null;
        }

        return Currency::of($this->currency)->toDecimal($this->totalAmountMinor);
    }

    public function getReturnUrl(): ?string
    {
        return $this->returnUrl;
    }

    /**
     * The page the visitor returns to after paying.
     */
    public function returnTo(?string $returnUrl): void
    {
        $this->assertOpen();
        $this->returnUrl = $returnUrl === '' ? null : $returnUrl;
    }

    public function getHoldStartedAt(): ?\DateTimeImmutable
    {
        return $this->holdStartedAt;
    }

    public function startHold(\DateTimeImmutable $at): void
    {
        $this->holdStartedAt = $at;
    }

    public function getHandledAt(): ?\DateTimeImmutable
    {
        return $this->handledAt;
    }

    public function markHandled(\DateTimeImmutable $at): void
    {
        $this->assertFollowedUp();
        $this->handledAt ??= $at;
    }

    public function markUnhandled(): void
    {
        $this->assertFollowedUp();
        $this->handledAt = null;
    }

    public function getInternalNote(): ?string
    {
        return $this->internalNote;
    }

    public function writeNote(?string $note): void
    {
        $this->internalNote = $note === '' ? null : $note;
    }

    /**
     * Erases what identifies the person once the retention period is over; the record of the submission stays.
     */
    public function anonymize(): void
    {
        $this->data = [];
        $this->searchText = SearchText::of($this->reference)->value;
        $this->answerKeys = AnswerKeys::none()->value;
        $this->returnUrl = null;
        $this->internalNote = null;
    }

    private function transitionTo(SubmissionStatus $status): void
    {
        if (! $this->status->canTransitionTo($status)) {
            throw new \DomainException(\sprintf('A %s submission cannot become %s.', $this->status->value, $status->value));
        }

        $this->status = $status;
    }

    private function assertOpen(): void
    {
        if ($this->status->isFinal()) {
            throw new \DomainException('The answers of a completed or cancelled submission do not change.');
        }
    }

    private function assertFollowedUp(): void
    {
        $this->form->followsUpSubmissions() || throw FollowUpIsOff::forForm($this->form->getUuid());
    }
}
