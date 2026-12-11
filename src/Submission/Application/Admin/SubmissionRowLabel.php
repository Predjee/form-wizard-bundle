<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\EmailAnswerInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldValueKind;
use Yiggle\Hive\Form\Domain\FieldType\FileAnswerInterface;
use Yiggle\Hive\Form\Domain\FieldType\RowContainerFieldTypeInterface;
use Yiggle\Hive\Submission\Application\FieldValue\DateAnswer;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Domain\Answer\Answer;
use Yiggle\Hive\Submission\Domain\Answer\Answers;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * What an inbox row is called and the short answers under it, so people on a form without name or email fields can
 * still be told apart.
 *
 * @internal
 */
final readonly class SubmissionRowLabel
{
    public const string TITLE = 'title';

    public const string SUMMARY = 'summary';

    private const string DOMAIN = 'admin';

    private const string SEPARATOR = ' · ';

    private const int SUMMARY_ANSWERS = 2;

    private const int MAX_LENGTH = 60;

    private const array SHORT_KINDS = [FieldValueKind::Text, FieldValueKind::Number, FieldValueKind::Date, FieldValueKind::Options];

    /**
     * Text the person did not type in short: a long text, or a value the site filled in.
     */
    private const array LONG_OR_SET_TYPES = [CoreFieldType::TEXTAREA, CoreFieldType::HIDDEN];

    public function __construct(
        private ConditionEvaluatorInterface $conditions,
        private FieldValueMapper $values,
        private FieldTypeRegistryInterface $fieldTypes,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param array<string, scalar|null> $columns the row's list fields, with `name` and `email` when known
     * @return array{title: string, summary: string|null}
     */
    public function label(SubmissionInterface $submission, array $columns, string $locale): array
    {
        $answers = $this->shortAnswers($submission, $locale);
        $title = self::filled($columns['name'] ?? null) ?? self::filled($columns['email'] ?? null);
        if ($title === null) {
            $title = array_shift($answers) ?? $this->translator->trans('yiggle_hive.submission.inbox.row_reference', [
                '%reference%' => $submission->getReference(),
            ], self::DOMAIN, $locale);
        }

        $summary = \array_slice(array_values(array_filter(
            $answers,
            static fn (string $answer): bool => preg_match('/(?<![\pL\pN])' . preg_quote($answer, '/') . '(?![\pL\pN])/iu', $title) !== 1,
        )), 0, self::SUMMARY_ANSWERS);

        return [
            self::TITLE => $title,
            self::SUMMARY => $summary === [] ? null : implode(self::SEPARATOR, $summary),
        ];
    }

    /**
     * The visible short answers in form order, each once, against the question as the person saw it.
     *
     * @return list<string>
     */
    private function shortAnswers(SubmissionInterface $submission, string $locale): array
    {
        $data = $submission->getData();
        $visible = $this->conditions->visibleFields($submission->answeredForm(), $data)->filter($data);

        $short = [];
        foreach (Answers::of($submission->getDefinition(), $visible, $this->fieldTypes->takesAnswers(...)) as $answer) {
            // A yes or no tells nobody apart, whatever kind of value its field type declares.
            $text = $answer->isGiven() && ! \is_bool($answer->value) && $this->isShortType($answer->field->type) ? $this->text($answer, $locale) : null;
            if ($text !== null && mb_strlen($text) <= self::MAX_LENGTH && ! \in_array($text, $short, true)) {
                $short[] = $text;
            }
        }

        return $short;
    }

    private function isShortType(string $type): bool
    {
        if (\in_array($type, self::LONG_OR_SET_TYPES, true) || ! $this->fieldTypes->has($type)) {
            return false;
        }
        $handler = $this->fieldTypes->get($type);

        return \in_array($handler->getValueKind(), self::SHORT_KINDS, true)
            && ! $handler instanceof EmailAnswerInterface
            && ! $handler instanceof FileAnswerInterface
            && ! $handler instanceof RowContainerFieldTypeInterface;
    }

    private function text(Answer $answer, string $locale): ?string
    {
        $kind = $this->fieldTypes->get($answer->field->type)->getValueKind();
        // A number reads as typed; the mapper would read 0 and 1 as no and yes.
        $value = match ($kind) {
            FieldValueKind::Number => $answer->value,
            FieldValueKind::Date => DateAnswer::fromStored($answer->value)?->format('d-m-Y'),
            default => $this->values->mapAnswer($answer),
        };
        if ($value instanceof TranslatableInterface) {
            $value = $value->trans($this->translator, $locale);
        }

        return \is_string($value) || \is_int($value) || \is_float($value) ? self::filled((string) $value) : null;
    }

    private static function filled(mixed $value): ?string
    {
        if (! \is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' || preg_match('/[\r\n]/', $value) === 1 ? null : $value;
    }
}
