<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Search;

use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldValueKind;
use Yiggle\Hive\Form\Domain\FieldType\FixedOptionsFieldTypeInterface;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;

/**
 * The questions the inbox filters on: one of the editor's own options, or yes and no. A type that brings its own
 * options, such as a country, is left out; a list that long is no filter.
 *
 * @internal
 */
final readonly class ChoiceAnswers
{
    private const array CHOICE_KINDS = [FieldValueKind::Options, FieldValueKind::YesNo];

    public function __construct(
        private FieldTypeRegistryInterface $fieldTypes,
    ) {
    }

    public function isChoice(string $type): bool
    {
        if (! $this->fieldTypes->has($type)) {
            return false;
        }
        $handler = $this->fieldTypes->get($type);

        return \in_array($handler->getValueKind(), self::CHOICE_KINDS, true) && ! $handler instanceof FixedOptionsFieldTypeInterface;
    }

    /**
     * @param array<string, mixed> $data answers by step uuid and field name, as stored
     */
    public function keysOf(FormDefinition $definition, array $data): AnswerKeys
    {
        return AnswerKeys::of($definition, $data, $this->isChoice(...));
    }
}
