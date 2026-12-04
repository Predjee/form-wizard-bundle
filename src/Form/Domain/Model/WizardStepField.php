<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;

/**
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'fw_step_fields')]
class WizardStepField
{
    #[ORM\Id]
    #[ORM\Column(name: 'uuid', type: 'string', length: 36)]
    private string $uuid;

    #[ORM\Column(name: 'position', type: 'integer')]
    private int $position = 0;

    #[ORM\Column(name: 'required', type: 'boolean')]
    private bool $required = false;

    /**
     * @var array<string, mixed>|null
     */
    #[ORM\Column(name: 'overrides', type: 'json', nullable: true)]
    private ?array $overrides = null;

    #[ORM\Column(name: 'include_in_admin_mail', type: 'boolean')]
    private bool $includeInAdminMail = true;

    #[ORM\Column(name: 'include_in_customer_mail', type: 'boolean')]
    private bool $includeInCustomerMail = true;

    #[ORM\Column(name: 'width', type: 'integer')]
    private int $width = 100;

    #[ORM\Column(name: 'base_price', type: 'decimal', precision: 10, scale: 2, nullable: true)]
    private ?string $basePrice = null;

    /**
     * @var array<string, mixed>|null
     */
    #[ORM\Column(name: 'conditions', type: 'json', nullable: true)]
    private ?array $conditions = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: WizardStep::class, inversedBy: 'stepFields')]
        #[ORM\JoinColumn(name: 'step_uuid', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
        private WizardStep $step,
        #[ORM\OneToOne(targetEntity: WizardField::class, cascade: ['persist'])]
        #[ORM\JoinColumn(name: 'field_uuid', referencedColumnName: 'uuid', nullable: false, onDelete: 'RESTRICT')]
        private readonly WizardField $field,
        ?string $uuid = null
    ) {
        $this->uuid = $uuid ?: Uuid::v7()->toRfc4122();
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

    public function getUuid(): string
    {
        return $this->uuid;
    }

    public function getStep(): WizardStep
    {
        return $this->step;
    }

    /**
     * Moves this field with its uuid and settings to another step; the caller sets the new position.
     */
    public function moveTo(WizardStep $step): self
    {
        if ($step === $this->step) {
            return $this;
        }

        $this->step->removeStepField($this);
        $this->step = $step;
        $step->addStepField($this);

        return $this;
    }

    public function getField(): WizardField
    {
        return $this->field;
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

    public function isRequired(): bool
    {
        return $this->required;
    }

    public function setRequired(bool $required): self
    {
        $this->required = $required;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getOverrides(): array
    {
        return $this->overrides ?? [];
    }

    /**
     * @param array<string, mixed>|null $overrides
     * @return $this
     */
    public function setOverrides(?array $overrides): self
    {
        $this->overrides = $overrides;

        return $this;
    }

    public function isIncludeInAdminMail(): bool
    {
        return $this->includeInAdminMail;
    }

    public function setIncludeInAdminMail(bool $includeInAdminMail): self
    {
        $this->includeInAdminMail = $includeInAdminMail;
        return $this;
    }

    public function isIncludeInCustomerMail(): bool
    {
        return $this->includeInCustomerMail;
    }

    public function setIncludeInCustomerMail(bool $includeInCustomerMail): self
    {
        $this->includeInCustomerMail = $includeInCustomerMail;
        return $this;
    }

    public function getWidth(): int
    {
        return $this->width;
    }

    public function setWidth(int $width): self
    {
        $this->width = $width;
        return $this;
    }

    public function getBasePrice(): ?string
    {
        return $this->basePrice;
    }

    public function setBasePrice(?string $basePrice): self
    {
        $this->basePrice = $basePrice;
        return $this;
    }
}
