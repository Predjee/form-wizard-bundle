<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Settings;

/**
 * A parameter of a settings field: a plain value, an expression Sulu evaluates, or a list of entries (choices).
 *
 * @api
 */
final readonly class SettingsFieldOption
{
    public const string STRING = 'string';

    public const string EXPRESSION = 'expression';

    public const string COLLECTION = 'collection';

    /**
     * @param list<array{name: string|int, value: string|null, title: string|null}> $entries title is a translation key
     */
    private function __construct(
        public string $name,
        public string $type,
        public string|int|bool|null $value = null,
        public array $entries = [],
    ) {
    }

    public static function value(string $name, string|int|bool $value): self
    {
        return new self($name, self::STRING, $value);
    }

    public static function expression(string $name, string $expression): self
    {
        return new self($name, self::EXPRESSION, $expression);
    }

    /**
     * @param list<array{name: string|int, value: string|null, title: string|null}> $entries
     */
    public static function collection(string $name, array $entries): self
    {
        return new self($name, self::COLLECTION, null, $entries);
    }
}
