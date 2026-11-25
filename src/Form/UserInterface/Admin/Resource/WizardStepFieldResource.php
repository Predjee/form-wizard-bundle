<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\UserInterface\Admin\Resource;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;

/**
 * @internal
 */
final readonly class WizardStepFieldResource implements \JsonSerializable
{
    /**
     * @var mixed[]
     */
    private array $dynamicData;

    /**
     * @param array<string, mixed>|null $conditions
     */
    public function __construct(
        public string $id,
        public string $type,
        public string $name,
        public string $label,
        public int $width,
        public bool $required,
        public bool $includeInAdminMail,
        public bool $includeInCustomerMail,
        public ?array $conditions = null,
        mixed ...$extra,
    ) {
        $this->dynamicData = $extra;
    }

    public static function fromEntity(WizardStepField $stepField): self
    {
        $field = $stepField->getField();
        $config = $field->getConfig();

        return new self(
            $stepField->getUuid(),
            $field->getType(),
            $field->getName(),
            $field->getLabel() ?? $field->getName(),
            $stepField->getWidth(),
            $stepField->isRequired(),
            $stepField->isIncludeInAdminMail(),
            $stepField->isIncludeInCustomerMail(),
            $stepField->getConditions()?->toArray(),
            ...$config
        );
    }

    /**
     * @return mixed[]
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'name' => $this->name,
            'label' => $this->label,
            'width' => $this->width,
            'required' => $this->required,
            'includeInAdminMail' => $this->includeInAdminMail,
            'includeInCustomerMail' => $this->includeInCustomerMail,
            ...$this->dynamicData,
            'conditions' => $this->conditions,
        ];
    }
}
