<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\Hive\Form\Domain\Definition\FormDefinition;

/**
 * A form's steps and questions as submissions were answered against them, stored once per content.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_form_definitions')]
#[ORM\Index(name: 'idx_hive_form_definitions_form', columns: ['form_uuid'])]
final class FormDefinitionRecord
{
    #[ORM\Id]
    #[ORM\Column(name: 'hash', type: 'string', length: 64)]
    private string $hash;

    #[ORM\Column(name: 'form_uuid', type: 'string', length: 36)]
    private string $formUuid;

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(name: 'definition', type: 'json')]
    private array $definition;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        FormDefinition $definition,
        \DateTimeImmutable $createdAt,
        /**
         * Built from the form as it was when 0.6 was installed, not when the submission was placed.
         */
        #[ORM\Column(name: 'reconstructed', type: 'boolean')]
        private bool $reconstructed = false,
    ) {
        $this->hash = $definition->hash();
        $this->formUuid = $definition->formUuid;
        $this->definition = $definition->toArray();
        $this->createdAt = $createdAt;
    }

    public function getHash(): string
    {
        return $this->hash;
    }

    public function getFormUuid(): string
    {
        return $this->formUuid;
    }

    public function definition(): FormDefinition
    {
        return FormDefinition::fromArray($this->definition);
    }

    public function isReconstructed(): bool
    {
        return $this->reconstructed;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
