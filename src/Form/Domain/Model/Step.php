<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Model;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Yiggle\Hive\Form\Domain\Condition\ConditionSet;

/**
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_steps')]
final class Step
{
    #[ORM\Id]
    #[ORM\Column(name: 'uuid', type: 'string', length: 36)]
    private string $uuid;

    #[ORM\ManyToOne(targetEntity: FormInterface::class, inversedBy: 'steps')] // Interface!
    #[ORM\JoinColumn(name: 'form_uuid', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
    private FormInterface $form;

    #[ORM\Column(name: 'title', type: 'string', length: 255)]
    private string $title = '';

    #[ORM\Column(name: 'position', type: 'integer')]
    private int $position = 0;

    /**
     * @var Collection<int, StepField>
     */
    #[ORM\OneToMany(targetEntity: StepField::class, mappedBy: 'step', cascade: ['persist', 'remove'])]
    #[ORM\OrderBy([
        'position' => 'ASC',
    ])]
    private Collection $stepFields;

    #[ORM\Column(name: 'step_instruction', type: 'text')]
    private string $stepInstruction = '';

    /**
     * @var array<string, mixed>|null
     */
    #[ORM\Column(name: 'conditions', type: 'json', nullable: true)]
    private ?array $conditions = null;

    /**
     * Key of the form kind's required step this step is, which the editor cannot remove.
     */
    #[ORM\Column(name: 'kind_step', type: 'string', length: 64, nullable: true)]
    private ?string $kindStep = null;

    /**
     * @param string|null $kindStep the step a form kind requires, which editors cannot remove
     */
    public function __construct(?string $uuid = null, ?string $kindStep = null)
    {
        $this->uuid = $uuid ?: Uuid::v7()->toRfc4122();
        $this->kindStep = $kindStep;
        $this->stepFields = new ArrayCollection();
    }

    public function getConditions(): ?ConditionSet
    {
        return $this->conditions !== null ? ConditionSet::fromArray($this->conditions) : null;
    }

    public function showWhen(?ConditionSet $conditions): self
    {
        $this->conditions = $conditions?->toArray();

        return $this;
    }

    public function getKindStep(): ?string
    {
        return $this->kindStep;
    }

    public function getUuid(): string
    {
        return $this->uuid;
    }

    public function getForm(): FormInterface
    {
        return $this->form;
    }

    public function attachTo(FormInterface $form): self
    {
        $this->form = $form;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function retitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function placeAt(int $position): self
    {
        $this->position = $position;

        return $this;
    }

    /**
     * @return list<StepField>
     */
    public function getStepFields(): array
    {
        $stepFields = $this->stepFields->toArray();

        usort(
            $stepFields,
            static fn (StepField $a, StepField $b): int =>
                $a->getPosition() <=> $b->getPosition()
        );

        return $stepFields;
    }

    public function addStepField(StepField $stepField): self
    {
        if (! $this->stepFields->contains($stepField)) {
            $this->stepFields->add($stepField);
        }

        return $this;
    }

    public function removeStepField(StepField $stepField): self
    {
        $this->stepFields->removeElement($stepField);

        return $this;
    }

    public function getStepInstruction(): string
    {
        return $this->stepInstruction;
    }

    public function instruct(string $instruction): self
    {
        $this->stepInstruction = $instruction;

        return $this;
    }
}
