<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Yiggle\Hive\Discount\Domain\DiscountCodeGenerator;

/**
 * Shared settings of a batch of generated single-use codes; its codes read the discount, validity, forms and
 * active state from here, so changing the series changes every code at once.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_discount_code_series')]
final class DiscountCodeSeries
{
    #[ORM\Id]
    #[ORM\Column(name: 'uuid', type: 'string', length: 36)]
    private string $uuid;

    #[ORM\Column(name: 'name', type: 'string', length: 120)]
    private string $name = '';

    #[ORM\Column(name: 'type', length: 20, enumType: DiscountType::class)]
    private DiscountType $type = DiscountType::Percentage;

    /**
     * Percentage (1–100) or a fixed amount in minor units.
     */
    #[ORM\Column(name: 'value', type: 'integer')]
    private int $value = 0;

    #[ORM\Column(name: 'valid_from', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $validFrom = null;

    #[ORM\Column(name: 'valid_until', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $validUntil = null;

    /**
     * Form UUIDs the codes are valid for; empty means every form.
     *
     * @var list<string>
     */
    #[ORM\Column(name: 'forms', type: 'json')]
    private array $forms = [];

    #[ORM\Column(name: 'active', type: 'boolean', options: [
        'default' => true,
    ])]
    private bool $active = true;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /**
     * Start of every code, so codes added later look like the first ones.
     */
    #[ORM\Column(name: 'prefix', type: 'string', length: 20, options: [
        'default' => '',
    ])]
    private string $prefix = '';

    /**
     * Characters after the prefix.
     */
    #[ORM\Column(name: 'code_length', type: 'integer', options: [
        'default' => DiscountCodeGenerator::DEFAULT_LENGTH,
    ])]
    private int $codeLength = DiscountCodeGenerator::DEFAULT_LENGTH;

    public function __construct(?string $uuid = null)
    {
        $this->uuid = $uuid ?: Uuid::v7()->toRfc4122();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function newCode(string $code): DiscountCode
    {
        return DiscountCode::inSeries($this, $code);
    }

    public function getUuid(): string
    {
        return $this->uuid;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function rename(string $name): self
    {
        $this->name = trim($name);

        return $this;
    }

    public function getType(): DiscountType
    {
        return $this->type;
    }

    public function changeType(DiscountType $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function getValue(): int
    {
        return $this->value;
    }

    public function changeValue(int $value): self
    {
        $this->value = max(0, $value);

        return $this;
    }

    public function getValidFrom(): ?\DateTimeImmutable
    {
        return $this->validFrom;
    }

    /**
     * The period the discount can be used in; either end may be open.
     */
    public function changeValidity(?\DateTimeImmutable $from, ?\DateTimeImmutable $until): self
    {
        if ($from !== null && $until !== null && $until < $from) {
            throw new \InvalidArgumentException('A discount cannot end before it starts.');
        }
        $this->validFrom = $from;
        $this->validUntil = $until;

        return $this;
    }

    public function getValidUntil(): ?\DateTimeImmutable
    {
        return $this->validUntil;
    }

    /**
     * @return list<string>
     */
    public function getForms(): array
    {
        return $this->forms;
    }

    /**
     * @param list<string> $forms
     */
    public function restrictToForms(array $forms): self
    {
        $this->forms = array_values(array_unique($forms));

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function activate(): self
    {
        $this->active = true;

        return $this;
    }

    public function deactivate(): self
    {
        $this->active = false;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getPrefix(): string
    {
        return $this->prefix;
    }

    public function getCodeLength(): int
    {
        return $this->codeLength;
    }

    /**
     * @throws \InvalidArgumentException for a prefix or length the generator refuses
     */
    public function changeCodeFormat(string $prefix, int $length): self
    {
        if ($length < DiscountCodeGenerator::MIN_LENGTH || $length > DiscountCodeGenerator::MAX_LENGTH) {
            throw new \InvalidArgumentException(\sprintf('A code is %d to %d characters long.', DiscountCodeGenerator::MIN_LENGTH, DiscountCodeGenerator::MAX_LENGTH));
        }
        $this->prefix = DiscountCodeGenerator::normalizePrefix($prefix);
        $this->codeLength = $length;

        return $this;
    }
}
