<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Definition;

use Yiggle\Hive\Form\Domain\Model\StepField;

/**
 * A question as visitors answered it: the step field and its field.
 *
 * @api
 */
final readonly class FieldDefinition
{
    /**
     * @param array<string, mixed>      $config
     * @param array<string, mixed>|null $conditions
     */
    public function __construct(
        public string $uuid,
        public string $name,
        public string $label,
        public string $type,
        public array $config,
        public bool $required,
        public int $width,
        public bool $includeInAdminMail,
        public bool $includeInCustomerMail,
        public ?string $basePrice,
        public ?array $conditions,
    ) {
    }

    /**
     * @internal
     */
    public static function of(StepField $stepField): self
    {
        $field = $stepField->getField();

        return new self(
            $stepField->getUuid(),
            $field->getName(),
            $field->getLabel(),
            $field->getType(),
            $field->getConfig(),
            $stepField->isRequired(),
            $stepField->getWidth(),
            $stepField->isIncludeInAdminMail(),
            $stepField->isIncludeInCustomerMail(),
            $stepField->getBasePrice(),
            $stepField->getConditions()?->toArray(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'label' => $this->label,
            'type' => $this->type,
            'config' => $this->config,
            'required' => $this->required,
            'width' => $this->width,
            'includeInAdminMail' => $this->includeInAdminMail,
            'includeInCustomerMail' => $this->includeInCustomerMail,
            'basePrice' => $this->basePrice,
            'conditions' => $this->conditions,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $config = $data['config'] ?? [];
        $conditions = $data['conditions'] ?? null;

        return new self(
            (string) ($data['uuid'] ?? ''),
            (string) ($data['name'] ?? ''),
            (string) ($data['label'] ?? ''),
            (string) ($data['type'] ?? ''),
            \is_array($config) ? self::stringKeys($config) : [],
            (bool) ($data['required'] ?? false),
            (int) ($data['width'] ?? 100),
            (bool) ($data['includeInAdminMail'] ?? true),
            (bool) ($data['includeInCustomerMail'] ?? true),
            isset($data['basePrice']) && \is_string($data['basePrice']) ? $data['basePrice'] : null,
            \is_array($conditions) ? self::stringKeys($conditions) : null,
        );
    }

    /**
     * @param array<mixed> $values
     * @return array<string, mixed>
     */
    private static function stringKeys(array $values): array
    {
        $result = [];
        foreach ($values as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }
}
