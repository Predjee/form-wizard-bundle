<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Application\Admin;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry;
use Yiggle\Hive\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\Condition\ConditionRule;
use Yiggle\Hive\Form\Domain\Condition\ConditionSet;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Submission\Application\Admin\SubmissionRowLabel;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\CheckboxFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\ChoiceWithPriceFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\EmailFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\HiddenFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\NumberFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\TextareaFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\TextFieldTypeHandler;
use Yiggle\Hive\Tests\Support\Submission\FieldValueMappers;

final class SubmissionRowLabelTest extends TestCase
{
    public function testTheNameWinsAndTheSummarySkipsWhatTheTitleShows(): void
    {
        $submission = $this->registration([
            'nickname' => 'Anna',
            'distance' => '10',
            'walkers' => 2,
        ]);

        self::assertSame([
            'title' => 'Anna de Vries',
            'summary' => '10 km · 2',
        ], $this->label($submission, [
            'name' => 'Anna de Vries',
            'email' => 'anna@example.com',
        ]));
    }

    public function testWithoutANameTheEmailAddressIsTheTitle(): void
    {
        self::assertSame('anna@example.com', $this->label($this->registration([
            'nickname' => 'Anna',
        ]), [
            'name' => ' ',
            'email' => 'anna@example.com',
        ])['title']);
    }

    public function testWithoutNameOrEmailTheFirstShortAnswerIsTheTitle(): void
    {
        self::assertSame([
            'title' => 'Sam',
            'summary' => '10 km · 2',
        ], $this->label($this->registration([
            'story' => 'A long text',
            'source' => 'newsletter',
            'agree' => true,
            'nickname' => 'Sam',
            'distance' => '10',
            'walkers' => 2,
        ]), []));
    }

    public function testAHiddenAnswerNeverShows(): void
    {
        self::assertSame([
            'title' => 'Sam',
            'summary' => '2',
        ], $this->label($this->registration([
            'nickname' => 'Sam',
            'distance' => '10',
            'walkers' => 2,
        ], hideDistance: true), []));
    }

    public function testWithoutAnyShortAnswerTheReferenceIsTheTitle(): void
    {
        $submission = $this->registration([
            'story' => 'Only a long text',
        ]);

        self::assertSame([
            'title' => 'yiggle_hive.submission.inbox.row_reference',
            'summary' => null,
        ], $this->label($submission, []));
    }

    /**
     * @param array<string, scalar|null> $columns
     * @return array{title: string, summary: string|null}
     */
    private function label(Submission $submission, array $columns): array
    {
        $translator = new IdentityTranslator();
        $fieldTypes = new FieldTypeRegistry(new ServiceLocator([
            CoreFieldType::TEXT => static fn (): TextFieldTypeHandler => new TextFieldTypeHandler(),
            CoreFieldType::TEXTAREA => static fn (): TextareaFieldTypeHandler => new TextareaFieldTypeHandler(),
            CoreFieldType::HIDDEN => static fn (): HiddenFieldTypeHandler => new HiddenFieldTypeHandler(),
            CoreFieldType::CHECKBOX => static fn (): CheckboxFieldTypeHandler => new CheckboxFieldTypeHandler(),
            CoreFieldType::EMAIL => static fn (): EmailFieldTypeHandler => new EmailFieldTypeHandler($translator),
            CoreFieldType::NUMBER => static fn (): NumberFieldTypeHandler => new NumberFieldTypeHandler($translator),
            CoreFieldType::CHOICE_WITH_PRICE => static fn (): ChoiceWithPriceFieldTypeHandler => new ChoiceWithPriceFieldTypeHandler($translator),
        ]));

        return new SubmissionRowLabel(new ConditionEvaluator(), FieldValueMappers::core(), $fieldTypes, $translator)
            ->label($submission, $columns, 'en');
    }

    /**
     * @param array<string, mixed> $answers
     */
    private function registration(array $answers, bool $hideDistance = false): Submission
    {
        $form = new Form('form');
        $step = new Step('about');
        self::field($step, 'story', CoreFieldType::TEXTAREA);
        self::field($step, 'source', CoreFieldType::HIDDEN);
        self::field($step, 'agree', CoreFieldType::CHECKBOX);
        self::field($step, 'mail', CoreFieldType::EMAIL);
        self::field($step, 'nickname', CoreFieldType::TEXT);
        $distance = self::field($step, 'distance', CoreFieldType::CHOICE_WITH_PRICE, [
            'options' => [[
                'value' => '10',
                'label' => '10 km',
            ]],
        ]);
        if ($hideDistance) {
            $distance->showWhen(new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference('about', 'agree'), ConditionOperator::IsChecked)]));
        }
        self::field($step, 'walkers', CoreFieldType::NUMBER);
        $form->addStep($step);

        $submission = new Submission($form, 'one');
        $submission->recordAnswers([
            'about' => [
                'mail' => 'anna@example.com',
                ...$answers,
            ],
        ], SearchText::none(), AnswerKeys::none());

        return $submission;
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function field(Step $step, string $name, string $type, array $config = []): StepField
    {
        $field = new Field($name);
        $field->rename($name);
        $field->changeType($type);
        $field->configure($config);
        $stepField = new StepField($step, $field);
        $step->addStepField($stepField);

        return $stepField;
    }
}
