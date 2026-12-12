<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Summary;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Domain\Answer\Answer;
use Yiggle\Hive\Submission\Domain\Answer\Answers;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Summarises the answers a visitor gave, with the display values the confirmation mail uses. Questions left
 * empty or hidden by a condition and display-only fields are left out, and so is a step without answers.
 *
 * @internal
 */
final readonly class AnswerSummaryBuilder
{
    private const string DATE_FORMAT = 'd-m-Y';

    public function __construct(
        private FieldTypeRegistryInterface $fieldTypes,
        private ConditionEvaluatorInterface $conditions,
        private FieldValueMapper $values,
        private TranslatorInterface $translator,
    ) {
    }

    public function ofSubmission(SubmissionInterface $submission): AnswerSummary
    {
        $data = $submission->getData();

        return $this->summarise($submission->getDefinition(), $this->conditions->visibleFields($submission->answeredForm(), $data)->filter($data));
    }

    /**
     * Answers that were not stored, such as those of an editor's preview.
     *
     * @param array<string, mixed> $data answers by step uuid and field name
     */
    public function ofForm(FormInterface $form, array $data): AnswerSummary
    {
        return $this->summarise(FormDefinition::of($form), $this->conditions->visibleFields($form, $data)->filter($data));
    }

    /**
     * @param array<string, mixed> $visibleData
     */
    private function summarise(FormDefinition $definition, array $visibleData): AnswerSummary
    {
        $questionsByStep = [];
        foreach (Answers::of($definition, $visibleData, $this->fieldTypes->takesAnswers(...)) as $answer) {
            $question = $answer->isGiven() ? $this->question($answer) : null;
            if ($question !== null) {
                $questionsByStep[$answer->stepUuid][] = $question;
            }
        }

        $steps = [];
        foreach ($definition->steps as $step) {
            if (isset($questionsByStep[$step->uuid])) {
                $steps[] = new AnsweredStep($step->title, $questionsByStep[$step->uuid]);
            }
        }

        return new AnswerSummary($steps);
    }

    private function question(Answer $answer): ?AnsweredQuestion
    {
        $label = $answer->field->label ?: $answer->field->name;
        $display = $this->values->mapAnswer($answer);

        if (self::isGroup($display)) {
            $entries = array_values(array_filter(array_map($this->entry(...), $display)));

            return $entries === [] ? null : AnsweredQuestion::group($label, $entries);
        }

        $text = $this->text($display);

        return $text === '' ? null : AnsweredQuestion::answer($label, $text);
    }

    /**
     * @param list<mixed> $entry the row's questions, each with "label" and "value"
     *
     * @return list<AnsweredQuestion>
     */
    private function entry(array $entry): array
    {
        $questions = [];
        foreach ($entry as $rowField) {
            $text = \is_array($rowField) ? $this->text($rowField['value'] ?? null) : '';
            if ($text !== '' && \is_array($rowField)) {
                $questions[] = AnsweredQuestion::answer(\is_scalar($rowField['label'] ?? null) ? (string) $rowField['label'] : '', $text);
            }
        }

        return $questions;
    }

    /**
     * @phpstan-assert-if-true list<list<mixed>> $display
     */
    private static function isGroup(mixed $display): bool
    {
        return \is_array($display) && $display !== [] && array_is_list($display)
            && array_all($display, static fn (mixed $entry): bool => \is_array($entry) && array_is_list($entry));
    }

    private function text(mixed $value): string
    {
        return trim(match (true) {
            $value instanceof TranslatableInterface => $value->trans($this->translator),
            $value instanceof \DateTimeInterface => $value->format(self::DATE_FORMAT),
            \is_bool($value) => $this->translator->trans($value ? 'yiggle_hive.form.value.yes' : 'yiggle_hive.form.value.no', [], 'yiggle_hive'),
            \is_array($value) => implode(', ', array_filter(array_map($this->text(...), $value), static fn (string $part): bool => $part !== '')),
            \is_scalar($value), $value instanceof \Stringable => (string) $value,
            default => '',
        });
    }
}
