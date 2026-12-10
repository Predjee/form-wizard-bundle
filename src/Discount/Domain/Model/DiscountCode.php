<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * A code of a series takes its discount, validity, forms and active state from the series and is used once;
 * its own active flag can only switch it off on its own.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_discount_codes')]
#[ORM\UniqueConstraint(name: 'hive_discount_codes_code', columns: ['code'])]
final class DiscountCode
{
    #[ORM\Id]
    #[ORM\Column(name: 'uuid', type: 'string', length: 36)]
    private string $uuid;

    #[ORM\Column(name: 'code', type: 'string', length: 64)]
    private string $code = '';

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

    #[ORM\ManyToOne(targetEntity: DiscountCodeSeries::class)]
    #[ORM\JoinColumn(name: 'series_uuid', referencedColumnName: 'uuid', nullable: true, onDelete: 'CASCADE')]
    private ?DiscountCodeSeries $series = null;

    /**
     * The visitor whose open payment holds a single-use code until `$heldUntil`.
     */
    #[ORM\Column(name: 'held_by', type: 'string', length: 36, nullable: true)]
    private ?string $heldBy = null;

    #[ORM\Column(name: 'held_until', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $heldUntil = null;

    /**
     * The submission the code was last used on.
     */
    #[ORM\Column(name: 'used_by', type: 'string', length: 36, nullable: true)]
    private ?string $usedBy = null;

    public function __construct(?string $uuid = null)
    {
        $this->uuid = $uuid ?: Uuid::v7()->toRfc4122();
        $this->createdAt = new \DateTimeImmutable();
    }

    public static function inSeries(DiscountCodeSeries $series, string $code): self
    {
        $discountCode = new self()->changeCode($code)->limitUses(1);
        $discountCode->series = $series;

        return $discountCode;
    }

    public static function normalize(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    /**
     * @param string|null $holder the visitor asking; their own hold does not count against them
     */
    public function isUsableFor(string $formUuid, \DateTimeImmutable $now, ?string $holder = null): bool
    {
        $validFrom = $this->getValidFrom();
        $validUntil = $this->getValidUntil();
        $forms = $this->getForms();

        return $this->isActive()
            && ($validFrom === null || $validFrom <= $now)
            && ($validUntil === null || $validUntil >= $now)
            && ($this->maxUses === null || $this->uses < $this->maxUses)
            && ($forms === [] || \in_array($formUuid, $forms, true))
            && ! $this->isHeldByOther($holder, $now);
    }

    /**
     * Only single-use codes are held while a payment is open; a shared code with a maximum is counted on completion.
     */
    public function isSingleUse(): bool
    {
        return $this->maxUses === 1;
    }

    public function isHeldByOther(?string $holder, \DateTimeImmutable $now): bool
    {
        return $this->heldBy !== null && $this->heldBy !== $holder && $this->heldUntil !== null && $this->heldUntil >= $now;
    }

    public function toApplied(): AppliedDiscount
    {
        return new AppliedDiscount($this->code, $this->getType(), $this->getValue());
    }

    public function getSeries(): ?DiscountCodeSeries
    {
        return $this->series;
    }

    public function getHeldBy(): ?string
    {
        return $this->heldBy;
    }

    public function getHeldUntil(): ?\DateTimeImmutable
    {
        return $this->heldUntil;
    }

    public function getUsedBy(): ?string
    {
        return $this->usedBy;
    }

    public function getUuid(): string
    {
        return $this->uuid;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function changeCode(string $code): self
    {
        $this->assertOwnTerms();
        $this->code = self::normalize($code);

        return $this;
    }

    public function getType(): DiscountType
    {
        return $this->series?->getType() ?? $this->type;
    }

    public function changeType(DiscountType $type): self
    {
        $this->assertOwnTerms();
        $this->type = $type;

        return $this;
    }

    public function getValue(): int
    {
        return $this->series?->getValue() ?? $this->value;
    }

    public function changeValue(int $value): self
    {
        $this->assertOwnTerms();
        $this->value = max(0, $value);

        return $this;
    }

    public function getValidFrom(): ?\DateTimeImmutable
    {
        return $this->series !== null ? $this->series->getValidFrom() : $this->validFrom;
    }

    /**
     * The period the discount can be used in; either end may be open.
     */
    public function changeValidity(?\DateTimeImmutable $from, ?\DateTimeImmutable $until): self
    {
        $this->assertOwnTerms();
        if ($from !== null && $until !== null && $until < $from) {
            throw new \InvalidArgumentException('A discount cannot end before it starts.');
        }
        $this->validFrom = $from;
        $this->validUntil = $until;

        return $this;
    }

    public function getValidUntil(): ?\DateTimeImmutable
    {
        return $this->series !== null ? $this->series->getValidUntil() : $this->validUntil;
    }

    public function getMaxUses(): ?int
    {
        return $this->maxUses;
    }

    public function limitUses(?int $maxUses): self
    {
        $this->assertOwnTerms();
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
        return $this->series?->getForms() ?? $this->forms;
    }

    /**
     * @param list<string> $forms
     */
    public function restrictToForms(array $forms): self
    {
        $this->assertOwnTerms();
        $this->forms = array_values(array_unique($forms));

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active && ($this->series?->isActive() ?? true);
    }

    /**
     * The code's own switch, without its series.
     */
    public function isSwitchedOn(): bool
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

    /**
     * A code of a series takes its terms from the series; on its own it can only be switched off.
     */
    private function assertOwnTerms(): void
    {
        if ($this->series !== null) {
            throw new \DomainException('A code of a series takes its terms from the series.');
        }
    }
}
