<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'fw_discount_codes')]
#[ORM\UniqueConstraint(name: 'fw_discount_codes_code', columns: ['code'])]
class DiscountCode
{
    #[ORM\Id]
    #[ORM\Column(name: 'uuid', type: 'string', length: 36)]
    private string $uuid;

    #[ORM\Column(name: 'code', type: 'string', length: 64)]
    private string $code = '';

    #[ORM\Column(name: 'type', length: 20, enumType: DiscountType::class)]
    private DiscountType $type = DiscountType::Percentage;

    /**
     * Percentage (1–100) or a fixed amount in cents.
     */
    #[ORM\Column(name: 'value', type: 'integer')]
    private int $value = 0;

    #[ORM\Column(name: 'valid_from', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $validFrom = null;

    #[ORM\Column(name: 'valid_until', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $validUntil = null;

    #[ORM\Column(name: 'max_uses', type: 'integer', nullable: true)]
    private ?int $maxUses = null;

    #[ORM\Column(name: 'uses', type: 'integer', options: [
        'default' => 0,
    ])]
    private int $uses = 0;

    /**
     * Form UUIDs the code is valid for; empty means every form.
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

    public function __construct(?string $uuid = null)
    {
        $this->uuid = $uuid ?: Uuid::v7()->toRfc4122();
        $this->createdAt = new \DateTimeImmutable();
    }

    public static function normalize(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    public function isUsableFor(string $formUuid, \DateTimeImmutable $now): bool
    {
        return $this->active
            && ($this->validFrom === null || $this->validFrom <= $now)
            && ($this->validUntil === null || $this->validUntil >= $now)
            && ($this->maxUses === null || $this->uses < $this->maxUses)
            && ($this->forms === [] || \in_array($formUuid, $this->forms, true));
    }

    public function toApplied(): AppliedDiscount
    {
        return new AppliedDiscount($this->code, $this->type, $this->value);
    }

    public function getUuid(): string
    {
        return $this->uuid;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): self
    {
        $this->code = self::normalize($code);

        return $this;
    }

    public function getType(): DiscountType
    {
        return $this->type;
    }

    public function setType(DiscountType $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function getValue(): int
    {
        return $this->value;
    }

    public function setValue(int $value): self
    {
        $this->value = max(0, $value);

        return $this;
    }

    public function getValidFrom(): ?\DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function setValidFrom(?\DateTimeImmutable $validFrom): self
    {
        $this->validFrom = $validFrom;

        return $this;
    }

    public function getValidUntil(): ?\DateTimeImmutable
    {
        return $this->validUntil;
    }

    public function setValidUntil(?\DateTimeImmutable $validUntil): self
    {
        $this->validUntil = $validUntil;

        return $this;
    }

    public function getMaxUses(): ?int
    {
        return $this->maxUses;
    }

    public function setMaxUses(?int $maxUses): self
    {
        $this->maxUses = $maxUses !== null && $maxUses > 0 ? $maxUses : null;

        return $this;
    }

    public function getUses(): int
    {
        return $this->uses;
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
    public function setForms(array $forms): self
    {
        $this->forms = array_values(array_unique($forms));

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): self
    {
        $this->active = $active;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
