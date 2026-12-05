<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Model;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;

/**
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'fw_steps')]
class WizardStep
{
    #[ORM\Id]
    #[ORM\Column(name: 'uuid', type: 'string', length: 36)]
    private string $uuid;

    #[ORM\ManyToOne(targetEntity: WizardFormInterface::class, inversedBy: 'steps')] // Interface!
    #[ORM\JoinColumn(name: 'form_uuid', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
    private WizardFormInterface $form;

    #[ORM\Column(name: 'title', type: 'string', length: 255)]
    private string $title = '';

    #[ORM\Column(name: 'position', type: 'integer')]
    private int $position = 0;

    /**
     * @var Collection<int, WizardStepField>
     */
    #[ORM\OneToMany(targetEntity: WizardStepField::class, mappedBy: 'step', cascade: ['persist', 'remove'])]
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
     * Key of the form kind's required step this step is, which the editor cannot remove (FW-992).
     */
    #[ORM\Column(name: 'kind_step', type: 'string', length: 64, nullable: true)]
    private ?string $kindStep = null;

    public function __construct(?string $uuid = null)
    {
        $this->uuid = $uuid ?: Uuid::v7()->toRfc4122();
        $this->stepFields = new ArrayCollection();
    }

    public function getConditions(): ?ConditionSet
    {
        return $this->conditions !== null ? ConditionSet::fromArray($this->conditions) : null;
    }

    public function setConditions(?ConditionSet $conditions): self
    {
        $this->conditions = $conditions?->toArray();

        return $this;
    }

    public function getKindStep(): ?string
    {
        return $this->kindStep;
    }

    public function setKindStep(?string $kindStep): self
    {
        $this->kindStep = $kindStep;

        return $this;
    }

    public function getUuid(): string
    {
        return $this->uuid;
    }

    public function getForm(): WizardFormInterface
    {
        return $this->form;
    }

    public function setForm(WizardFormInterface $form): self
    {
        $this->form = $form;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): self
    {
        $this->position = $position;

        return $this;
    }

    /**
     * @return list<WizardStepField>
     */
    public function getStepFields(): array
    {
        $stepFields = $this->stepFields->toArray();

        usort(
            $stepFields,
            static fn (WizardStepField $a, WizardStepField $b): int =>
                $a->getPosition() <=> $b->getPosition()
        );

        return $stepFields;
    }

    public function addStepField(WizardStepField $stepField): self
    {
        if (! $this->stepFields->contains($stepField)) {
            $this->stepFields->add($stepField);
        }

        return $this;
    }

    public function removeStepField(WizardStepField $stepField): self
    {
        $this->stepFields->removeElement($stepField);

        return $this;
    }

    public function getStepInstruction(): string
    {
        return $this->stepInstruction;
    }

    public function setStepInstruction(string $instruction): self
    {
        $this->stepInstruction = $instruction;

        return $this;
    }
}
