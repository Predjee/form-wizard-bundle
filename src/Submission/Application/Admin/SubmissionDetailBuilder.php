<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Everything an editor needs to handle one submission, as typed sections: the answers by label, what happened when
 * and whatever other contexts contribute, such as the payment.
 *
 * @internal
 */
final readonly class SubmissionDetailBuilder
{
    private const string DOMAIN = 'admin';

    private const string ADMIN_API = '/admin/api/hive/';

    private const string CURRENT_QUESTIONS = 'yiggle_hive.submission.inbox.detail.current_questions';

    /**
     * @param iterable<SubmissionDetailContributorInterface> $contributors
     */
    public function __construct(
        private FieldValueMapper $values,
        private ConditionEvaluatorInterface $conditions,
        private FieldTypeRegistryInterface $fieldTypes,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
        #[AutowireIterator(SubmissionDetailContributorInterface::TAG)]
        private iterable $contributors = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(SubmissionInterface $submission, string $locale): array
    {
        $form = $submission->answeredForm();
        $data = $submission->getData();
        $visible = $this->conditions->visibleFields($form, $data)->filter($data);

        return [
            'id' => $submission->getUuid(),
            'reference' => $submission->getReference(),
            'status' => $this->translator->trans('yiggle_hive.submission.status.' . $submission->getStatus()->value, [], 'yiggle_hive', $locale),
            'handled' => $submission->getHandledAt() !== null,
            'internalNote' => $submission->getInternalNote(),
            'sections' => array_map(
                fn (SubmissionDetailSection $section): array => $section->toArray($this->endpoint(...)),
                $this->sections($submission, $locale, $this->steps($form, $visible, $locale)),
            ),
        ];
    }

    /**
     * The answers per step, without display-only fields and steps without answers.
     *
     * @param array<string, array<string, mixed>> $visible
     *
     * @return list<array{title: string, answers: list<array{label: string, value: string, rows?: list<list<array{label: string, value: string}>>}>}>
     */
    private function steps(FormInterface $form, array $visible, string $locale): array
    {
        $steps = [];
        foreach ($form->getOrderedSteps() as $step) {
            $answers = [];
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if (! $this->fieldTypes->takesAnswers($field->getType())) {
                    continue;
                }
                $value = $this->values->map($field, $visible[$step->getUuid()][$field->getName()] ?? null);
                $label = $field->getLabel() ?: $field->getName();
                $rows = $this->rows($field, $value, $locale);
                $answers[] = $rows === null ? [
                    'label' => $label,
                    'value' => $this->display($value, $locale),
                ] : [
                    'label' => $label,
                    'value' => $rows === [] ? '–' : (string) \count($rows),
                    'rows' => $rows,
                ];
            }
            if ($answers !== []) {
                $steps[] = [
                    'title' => $step->getTitle(),
                    'answers' => $answers,
                ];
            }
        }

        return $steps;
    }

    /**
     * The entries of a repeatable group, each as label and value per filled-in field; null for any other field.
     *
     * @return list<list<array{label: string, value: string}>>|null
     */
    private function rows(Field $field, mixed $value, string $locale): ?array
    {
        if (($field->getConfig()['rowFields'] ?? []) === []) {
            return null;
        }
        if (! \is_array($value) || ! array_is_list($value)) {
            return [];
        }

        $rows = [];
        foreach ($value as $entry) {
            $fields = [];
            foreach (\is_array($entry) ? $entry : [] as $item) {
                if (! \is_array($item) || ! \is_string($item['label'] ?? null)) {
                    continue;
                }
                $text = $this->display($item['value'] ?? null, $locale);
                if ($text !== '–') {
                    $fields[] = [
                        'label' => $item['label'],
                        'value' => $text,
                    ];
                }
            }
            if ($fields !== []) {
                $rows[] = $fields;
            }
        }

        return $rows;
    }

    /**
     * @param list<array{title: string, answers: list<array{label: string, value: string, rows?: list<list<array{label: string, value: string}>>}>}> $steps
     *
     * @return list<SubmissionDetailSection>
     */
    private function sections(SubmissionInterface $submission, string $locale, array $steps): array
    {
        $sections = $steps === [] ? [] : [SubmissionDetailSection::answers($steps)];
        if ($steps !== [] && $submission->isDefinitionReconstructed()) {
            $sections[] = SubmissionDetailSection::notice(NoticeTone::Info, $this->translator->trans(self::CURRENT_QUESTIONS, [], self::DOMAIN, $locale));
        }
        foreach ($this->contributors as $contributor) {
            $contributed = $contributor->sections($submission, $locale);
            $this->assertAllowedActions($contributor, $contributed);
            $sections = [...$sections, ...$contributed];
        }
        $sections[] = SubmissionDetailSection::history($this->timeline($submission, $locale));

        // usort is stable, so sections of one type keep the core-first, contributor order.
        usort($sections, static fn (SubmissionDetailSection $a, SubmissionDetailSection $b): int => $a->type->position() <=> $b->type->position());

        return $sections;
    }

    /**
     * @param list<SubmissionDetailSection> $sections
     */
    private function assertAllowedActions(SubmissionDetailContributorInterface $contributor, array $sections): void
    {
        $allowed = $contributor->actionRoutes();
        foreach ($sections as $section) {
            foreach ($section->actions as $action) {
                if (! \in_array($action->route, $allowed, true)) {
                    throw new \LogicException(\sprintf('The action "%s" of %s posts to route "%s", which is not in its actionRoutes().', $action->key, $contributor::class, $action->route));
                }
            }
        }
    }

    private function endpoint(SectionAction $action): string
    {
        $path = $this->urls->generate($action->route, $action->parameters, UrlGeneratorInterface::ABSOLUTE_PATH);
        if (! str_starts_with($path, self::ADMIN_API)) {
            throw new \LogicException(\sprintf('The action "%s" posts to "%s", outside the Yiggle Hive admin API.', $action->key, $path));
        }

        return $path;
    }

    /**
     * @return list<array{label: string, at: string}>
     */
    private function timeline(SubmissionInterface $submission, string $locale): array
    {
        // [label key, moment, rank]; the rank orders events of the same second in their natural sequence.
        $events = [['created', $submission->getCreatedAt(), 0]];
        foreach ($this->contributors as $contributor) {
            foreach ($contributor->timeline($submission) as [$key, $at]) {
                $events[] = [$key, $at, str_starts_with($key, 'mail.') ? 3 : 1];
            }
        }
        if ($submission->getCompletedAt() !== null) {
            $events[] = ['completed', $submission->getCompletedAt(), 2];
        }
        if ($submission->getHandledAt() !== null) {
            $events[] = ['handled', $submission->getHandledAt(), 4];
        }
        usort($events, static fn (array $a, array $b): int => [$a[1], $a[2]] <=> [$b[1], $b[2]]);

        return array_map(fn (array $event): array => [
            'label' => $this->label('yiggle_hive.submission.timeline.' . $event[0], $locale),
            'at' => $event[1]->format(\DATE_ATOM),
        ], $events);
    }

    private function label(string $key, string $locale): string
    {
        $label = $this->translator->trans($key, [], self::DOMAIN, $locale);

        return $label === $key ? $this->translator->trans('yiggle_hive.submission.timeline.mail.other', [], self::DOMAIN, $locale) : $label;
    }

    private function display(mixed $value, string $locale): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '–';
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('d-m-Y');
        }
        if ($value instanceof TranslatableInterface) {
            return $value->trans($this->translator, $locale);
        }
        if (\is_bool($value)) {
            return $this->translator->trans($value ? 'yiggle_hive.form.value.yes' : 'yiggle_hive.form.value.no', [], 'yiggle_hive', $locale);
        }
        if (\is_array($value)) {
            $parts = [];
            foreach ($value as $key => $item) {
                $text = \is_array($item) ? '(' . $this->display($item, $locale) . ')' : $this->display($item, $locale);
                $parts[] = \is_string($key) ? $key . ': ' . $text : $text;
            }

            return implode(array_is_list($value) && ! array_filter($value, \is_array(...)) ? ', ' : '; ', $parts);
        }

        return \is_scalar($value) || $value instanceof \Stringable ? (string) $value : '–';
    }
}
