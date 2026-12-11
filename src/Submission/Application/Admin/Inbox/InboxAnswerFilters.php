<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin\Inbox;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Export\ExportFilterFactory;
use Yiggle\Hive\Submission\Application\Search\ChoiceAnswers;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;

/**
 * The choice questions of a form the inbox filters on, and the editor's choice turned into a filter. Only questions
 * and options of that form are accepted, so nothing arbitrary reaches the query.
 *
 * @internal
 *
 * @phpstan-type InboxQuestion array{key: string, label: string, stepTitle: string, options: list<array{value: string, label: string}>}
 */
final readonly class InboxAnswerFilters
{
    private const string DOMAIN = 'admin';

    public function __construct(
        private ExportFilterFactory $exportFilters,
        private ChoiceAnswers $choices,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return list<InboxQuestion>
     */
    public function questions(FormInterface $form, string $locale): array
    {
        return array_values(array_map(fn (array $question): array => [
            ...$question,
            'options' => array_map(fn (array $option): array => [
                'value' => $option['value'],
                'label' => $option['label'] !== '' ? $option['label'] : $this->yesNoLabel($option['value'], $locale),
            ], $question['options']),
        ], $this->offered($form)));
    }

    /**
     * @param array<mixed> $chosen values by question key, as the inbox sends them
     *
     * @return array<string, non-empty-list<string>>
     *
     * @throws \InvalidArgumentException when a question or value is not one of the form
     */
    public function answersFrom(FormInterface $form, array $chosen): array
    {
        $questions = $this->offered($form);
        $answers = [];
        foreach ($chosen as $key => $values) {
            $question = $questions[$key] ?? throw new \InvalidArgumentException('Unknown question in the answer filter.');
            $offered = array_column($question['options'], 'value');
            $picked = [];
            foreach (\is_array($values) ? $values : [$values] as $value) {
                \is_string($value) && \in_array($value, $offered, true) || throw new \InvalidArgumentException('Unknown option in the answer filter.');
                $picked[$value] = true;
            }
            if ($picked !== []) {
                $answers[(string) $key] = array_map(strval(...), array_keys($picked));
            }
        }

        return $answers;
    }

    /**
     * @return array<string, InboxQuestion>
     */
    private function offered(FormInterface $form): array
    {
        $offered = [];
        foreach ($this->exportFilters->questions($form) as $field) {
            if (! $this->choices->isChoice($field['type']) || $field['options'] === []) {
                continue;
            }
            $key = AnswerKeys::question($field['step'], $field['group'], $field['field']);
            $offered[$key] = [
                'key' => $key,
                'label' => $field['label'],
                'stepTitle' => $field['stepTitle'],
                'options' => $field['options'],
            ];
        }

        return $offered;
    }

    private function yesNoLabel(string $value, string $locale): string
    {
        return $this->translator->trans('yiggle_hive.form.condition.' . ($value === '1' ? 'yes' : 'no'), [], self::DOMAIN, $locale);
    }
}
