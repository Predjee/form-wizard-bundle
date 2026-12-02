<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Validation;

/**
 * Thrown when an admin submits a wizard definition that cannot be stored.
 *
 * Throw it from a `WizardFormAdminSectionInterface::write()` to answer with a readable 422. The optional step id,
 * step field id and row field position let the visual builder point the editor to the part that needs a change; the
 * property names the form setting that needs one.
 *
 * @api
 */
final class InvalidWizardDefinition extends \InvalidArgumentException
{
    public function __construct(
        string $message = '',
        int $code = 0,
        ?\Throwable $previous = null,
        public readonly ?string $stepId = null,
        public readonly ?string $fieldId = null,
        public readonly ?int $row = null,
        public readonly ?string $property = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * A form setting that needs a change; the message is a translation key in the `admin` domain.
     */
    public static function forSetting(string $property, string $messageKey): self
    {
        return new self($messageKey, property: $property);
    }

    /**
     * The same problem located at a step, field or row field; a location that is already known is kept.
     */
    public function at(string $stepId, ?string $fieldId = null, ?int $row = null): self
    {
        if ($this->stepId !== null) {
            return $this;
        }

        return new self($this->getMessage(), $this->getCode(), $this->getPrevious(), $stepId, $fieldId, $row, $this->property);
    }

    /**
     * @return array{step: string, field: string|null, row: int|null}|null
     */
    public function location(): ?array
    {
        return $this->stepId === null ? null : [
            'step' => $this->stepId,
            'field' => $this->fieldId,
            'row' => $this->row,
        ];
    }
}
