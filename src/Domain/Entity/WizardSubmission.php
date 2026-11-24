<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Submission\SubmissionStatus;
use Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository\WizardSubmissionRepository;

#[ORM\Entity(repositoryClass: WizardSubmissionRepository::class)]
#[ORM\Table(name: 'fw_submission')]
class WizardSubmission implements WizardSubmissionInterface
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $uuid;

    #[ORM\ManyToOne(targetEntity: WizardFormInterface::class, inversedBy: 'submissions')]
    #[ORM\JoinColumn(name: 'form_uuid', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
    private WizardFormInterface $form;

    /**
     * @var array<string, mixed> $data
     */
    #[ORM\Column(type: 'json')]
    private array $data = [];

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(length: 20, enumType: SubmissionStatus::class)]
    private SubmissionStatus $status;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $totalAmountCents = null;

    #[ORM\Column(type: 'string', length: 3, options: [
        'default' => 'EUR',
    ])]
    private string $currency = 'EUR';

    #[ORM\Column(name: 'return_url', type: 'string', length: 2048, nullable: true)]
    private ?string $returnUrl = null;

    /**
     * @var Collection<int, SubmissionPayment>
     */
    #[ORM\OneToMany(targetEntity: SubmissionPayment::class, mappedBy: 'submission', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy([
        'createdAt' => 'ASC',
        'id' => 'ASC',
    ])]
    private Collection $payments;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $handledAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $internalNote = null;

    public function __construct(?string $uuid = null)
    {
        $this->uuid = $uuid ?: Uuid::v7()->toRfc4122();
        $this->createdAt = new \DateTimeImmutable();
        $this->status = SubmissionStatus::Submitted;
        $this->payments = new ArrayCollection();
    }

    public function getUuid(): string
    {
        return $this->uuid;
    }

    public function getForm(): WizardFormInterface
    {
        return $this->form;
    }

    public function setForm(WizardFormInterface $form): static
    {
        $this->form = $form;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getStatus(): SubmissionStatus
    {
        return $this->status;
    }

    public function setStatus(SubmissionStatus $status): static
    {
        $this->status = $status;
        if ($status === SubmissionStatus::Completed) {
            $this->completedAt ??= new \DateTimeImmutable();
        }

        return $this;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function getTotalAmountCents(): ?int
    {
        return $this->totalAmountCents;
    }

    public function setTotalAmountCents(?int $cents): static
    {
        $this->totalAmountCents = $cents;
        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): static
    {
        $this->currency = strtoupper($currency);
        return $this;
    }

    public function getTotalAmount(): ?string
    {
        if ($this->totalAmountCents === null) {
            return null;
        }

        return number_format($this->totalAmountCents / 100, 2, '.', '');
    }

    public function getReturnUrl(): ?string
    {
        return $this->returnUrl;
    }

    public function setReturnUrl(?string $returnUrl): static
    {
        $this->returnUrl = $returnUrl;

        return $this;
    }

    public function getPayments(): array
    {
        return array_values($this->payments->toArray());
    }

    public function getLatestPayment(): ?SubmissionPayment
    {
        $latest = $this->payments->last();

        return $latest instanceof SubmissionPayment ? $latest : null;
    }

    public function addPayment(SubmissionPayment $payment): static
    {
        if ($payment->getSubmission() !== $this) {
            throw new \InvalidArgumentException('The payment belongs to another submission.');
        }
        if (! $this->payments->contains($payment)) {
            $this->payments->add($payment);
        }

        return $this;
    }

    public function getHandledAt(): ?\DateTimeImmutable
    {
        return $this->handledAt;
    }

    public function setHandledAt(?\DateTimeImmutable $handledAt): static
    {
        $this->handledAt = $handledAt;

        return $this;
    }

    public function getInternalNote(): ?string
    {
        return $this->internalNote;
    }

    public function setInternalNote(?string $internalNote): static
    {
        $this->internalNote = $internalNote;

        return $this;
    }
}
