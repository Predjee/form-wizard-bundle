<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Domain\Model;

/**
 * What a reservation holds places of: a form with a maximum, one of its options with places, or an item an
 * availability of the host knows, such as a product in a shop. The bundle's own references start with `form:`.
 *
 * @api
 */
final readonly class ItemReference implements \Stringable
{
    public const int MAX_LENGTH = 255;

    private const string FORM_PREFIX = 'form:';

    private const string OPTION_SEPARATOR = ':option:';

    public string $value;

    public function __construct(string $value)
    {
        if ($value === '' || \strlen($value) > self::MAX_LENGTH || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            throw new \InvalidArgumentException(\sprintf('An item reference has 1 to %d printable characters.', self::MAX_LENGTH));
        }
        $this->value = $value;
    }

    #[\Override]
    public function __toString(): string
    {
        return $this->value;
    }

    /**
     * The places of a form with a maximum number of registrations.
     */
    public static function form(string $formUuid): self
    {
        return new self(self::FORM_PREFIX . $formUuid);
    }

    /**
     * The places of one option of a choice field; a long option value is shortened to its hash.
     */
    public static function option(string $formUuid, string $stepUuid, string $fieldName, string $value): self
    {
        $reference = self::FORM_PREFIX . $formUuid . self::OPTION_SEPARATOR . $stepUuid . ':' . $fieldName . ':' . $value;
        if (\strlen($reference) > self::MAX_LENGTH) {
            $reference = self::FORM_PREFIX . $formUuid . self::OPTION_SEPARATOR . $stepUuid . ':' . $fieldName . ':#' . hash('sha256', $value);
        }

        return new self($reference);
    }

    /**
     * The prefix every reference of the form's own items starts with.
     */
    public static function formPrefix(string $formUuid): string
    {
        return self::FORM_PREFIX . $formUuid;
    }

    /**
     * The form uuid of one of the bundle's own references, or null for an item of another availability.
     */
    public function formUuid(): ?string
    {
        if (preg_match('/^form:([0-9A-Za-z-]{1,36})(?::option:|$)/', $this->value, $match) !== 1) {
            return null;
        }

        return $match[1];
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
