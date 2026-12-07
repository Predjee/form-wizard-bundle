<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;

/**
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'fw_fields')]
class WizardField
{
    #[ORM\Id]
    #[ORM\Column(name: 'uuid', type: 'string', length: 36)]
    private string $uuid;

    #[ORM\Column(name: 'name', type: 'string', length: 255)]
    private string $name = '';

    #[ORM\Column(name: 'label', type: 'string', length: 255)]
    private string $label = '';

    #[ORM\Column(name: 'type', type: 'string', length: 64)]
    private string $type = 'text_line';

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(name: 'config', type: 'json')]
    private array $config = [];

    /**
     * Options of an option source, filled in after loading and never stored.
     *
     * @var list<array<string, mixed>>|null
     */
    private ?array $sourcedOptions = null;

    public function __construct(?string $uuid = null)
    {
        $this->uuid = $uuid ?: Uuid::v7()->toRfc4122();
    }

    public function getUuid(): string
    {
        return $this->uuid;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $name = trim($name);
        if ($name === '') {
            throw new \InvalidArgumentException('Field name cannot be empty.');
        }

        $this->name = $name;

        return $this;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(?string $label): static
    {
        $label = $label === null ? null : trim($label);

        if ($label === '') {
            throw new \InvalidArgumentException('Field label cannot be empty.');
        }

        $this->label = $label ?? '';

        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    /**
     * The stored configuration; a field with an option source gets that source's options.
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        if ($this->getOptionSource() === null) {
            return $this->config;
        }

        return [
            ...$this->config,
            'options' => $this->sourcedOptions ?? [],
        ];
    }

    /**
     * Options from a source are never stored, so the source stays the only place they change.
     *
     * @param array<string, mixed> $config
     */
    public function setConfig(array $config): static
    {
        $this->sourcedOptions = null;
        $this->config = $config;
        if ($this->getOptionSource() !== null) {
            unset($this->config['options']);
        }

        return $this;
    }

    /**
     * The key of the source a choice-with-price field takes its options from; other types have none.
     */
    public function getOptionSource(): ?string
    {
        $source = $this->config['optionSource'] ?? null;

        return $this->type === CoreFieldType::CHOICE_WITH_PRICE && \is_string($source) && $source !== '' ? $source : null;
    }

    /**
     * @param list<array<string, mixed>> $options
     */
    public function useSourcedOptions(array $options): void
    {
        $this->sourcedOptions = $options;
    }
}
