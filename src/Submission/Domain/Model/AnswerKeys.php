<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Model;

use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;

/**
 * The choices a person made, one key per question and chosen value, so the inbox filters on answers in the query.
 * A question inside a repeatable group holds the choices of every row.
 *
 * @internal
 */
final readonly class AnswerKeys
{
    /**
     * Never part of a key, so a key cannot run into its neighbour.
     */
    private const string SEPARATOR = "\x1F";

    private const string PATH_SEPARATOR = '::';

    private function __construct(
        public string $value,
    ) {
    }

    /**
     * @param array<string, mixed>   $data       answers by step uuid and field name, as stored
     * @param \Closure(string): bool $isChoice   whether a field type is a choice question
     */
    public static function of(FormDefinition $definition, array $data, \Closure $isChoice): self
    {
        $keys = [];
        foreach ($definition->steps as $step) {
            $answers = \is_array($data[$step->uuid] ?? null) ? $data[$step->uuid] : [];
            foreach ($step->fields as $field) {
                if ($field->type !== CoreFieldType::REPEATABLE_GROUP) {
                    if ($isChoice($field->type)) {
                        array_push($keys, ...self::keysOf(self::question($step->uuid, null, $field->name), $answers[$field->name] ?? null));
                    }
                    continue;
                }

                $rows = \is_array($answers[$field->name] ?? null) ? $answers[$field->name] : [];
                foreach (\is_array($field->config['rowFields'] ?? null) ? $field->config['rowFields'] : [] as $rowField) {
                    if (! \is_array($rowField) || ! \is_string($rowField['name'] ?? null) || ! \is_string($rowField['type'] ?? null) || ! $isChoice($rowField['type'])) {
                        continue;
                    }
                    $question = self::question($step->uuid, $field->name, $rowField['name']);
                    foreach ($rows as $row) {
                        array_push($keys, ...self::keysOf($question, \is_array($row) ? $row[$rowField['name']] ?? null : null));
                    }
                }
            }
        }

        return self::fromKeys($keys);
    }

    public static function none(): self
    {
        return new self('');
    }

    /**
     * How a question is named in a key: its step, the repeatable group it sits in, and its field name.
     */
    public static function question(string $stepUuid, ?string $group, string $field): string
    {
        return implode(self::PATH_SEPARATOR, array_filter([$stepUuid, $group, $field], static fn (?string $part): bool => $part !== null));
    }

    /**
     * The text a stored value contains when the person chose this value for this question.
     */
    public static function needle(string $question, string $value): string
    {
        return self::SEPARATOR . self::key($question, $value) . self::SEPARATOR;
    }

    /**
     * @param list<string> $keys
     */
    private static function fromKeys(array $keys): self
    {
        $keys = array_values(array_unique($keys));

        return new self($keys === [] ? '' : self::SEPARATOR . implode(self::SEPARATOR, $keys) . self::SEPARATOR);
    }

    /**
     * A multiple choice holds a list; yes and no are stored as booleans or as 1 and 0, and read as 1 and 0.
     *
     * @return list<string>
     */
    private static function keysOf(string $question, mixed $answer): array
    {
        $keys = [];
        foreach (\is_array($answer) ? $answer : [$answer] as $value) {
            if (\is_scalar($value) && $value !== '') {
                $keys[] = self::key($question, \is_bool($value) ? ($value ? '1' : '0') : (string) $value);
            }
        }

        return $keys;
    }

    private static function key(string $question, string $value): string
    {
        return str_replace(self::SEPARATOR, '', $question . '=' . $value);
    }
}
