<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\FieldValue;

use Symfony\Component\Intl\Countries;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A stored country code shown as the country's name in the language of the mail, export or admin view.
 *
 * @internal
 */
final readonly class CountryName implements TranslatableInterface, \Stringable
{
    private function __construct(
        private string $code,
    ) {
    }

    public function __toString(): string
    {
        return $this->code;
    }

    public static function fromValue(mixed $value): mixed
    {
        return \is_string($value) && Countries::exists($value) ? new self($value) : $value;
    }

    #[\Override]
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return Countries::getName($this->code, $locale ?? $translator->getLocale());
    }
}
