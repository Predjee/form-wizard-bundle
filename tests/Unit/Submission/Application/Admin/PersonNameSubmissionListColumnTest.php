<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Application\Admin;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Submission\Application\Admin\PersonNameSubmissionListColumn;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;

final class PersonNameSubmissionListColumnTest extends TestCase
{
    public function testTheNameJoinsFirstAndLastNameInThatOrder(): void
    {
        $form = new Form('form');
        $step = new Step('about');
        self::field($step, 'achternaam', CoreFieldType::TEXT, 'last_name');
        self::field($step, 'voornaam', CoreFieldType::TEXT, 'first_name');
        $form->addStep($step);

        $columns = new PersonNameSubmissionListColumn()->columns([
            self::submission($form, 'both', [
                'voornaam' => ' Anna ',
                'achternaam' => 'de Vries',
            ]),
            self::submission($form, 'first', [
                'voornaam' => 'Bram',
                'achternaam' => '',
            ]),
            self::submission($form, 'none', [
                'voornaam' => ['not text'],
            ]),
        ], 'en');

        self::assertSame([
            'both' => [
                'name' => 'Anna de Vries',
            ],
            'first' => [
                'name' => 'Bram',
            ],
        ], $columns);
    }

    public function testAFormWithoutNameFieldsGivesNoName(): void
    {
        $form = new Form('form');
        $step = new Step('about');
        self::field($step, 'city', CoreFieldType::TEXT, null);
        self::field($step, 'country', CoreFieldType::COUNTRY, null);
        $form->addStep($step);

        self::assertSame([], new PersonNameSubmissionListColumn()->columns([
            self::submission($form, 'one', [
                'city' => 'Emmen',
                'country' => 'NL',
            ]),
        ], 'en'));
    }

    public function testWithoutNameRolesTheNameComesFromFieldsNamedForIt(): void
    {
        $form = new Form('form');
        $step = new Step('about');
        self::field($step, 'lastName', CoreFieldType::TEXT, null);
        self::field($step, 'first_name', CoreFieldType::TEXT, null);
        self::field($step, 'naam', CoreFieldType::TEXT, null);
        $form->addStep($step);

        self::assertSame([
            'one' => [
                'name' => 'Anna de Vries',
            ],
        ], new PersonNameSubmissionListColumn()->columns([
            self::submission($form, 'one', [
                'first_name' => 'Anna',
                'lastName' => 'de Vries',
                'naam' => 'Ignored while first and last name exist',
            ]),
        ], 'en'));
    }

    public function testWithoutFirstAndLastNameAFullNameFieldIsUsed(): void
    {
        $form = new Form('form');
        $step = new Step('about');
        self::field($step, 'Full Name', CoreFieldType::TEXT, null);
        $form->addStep($step);

        self::assertSame([
            'one' => [
                'name' => 'Ada Lovelace',
            ],
        ], new PersonNameSubmissionListColumn()->columns([
            self::submission($form, 'one', [
                'Full Name' => 'Ada Lovelace',
            ]),
        ], 'en'));
    }

    public function testARoleWinsOverAFieldNamedForTheName(): void
    {
        $form = new Form('form');
        $step = new Step('about');
        self::field($step, 'naam', CoreFieldType::TEXT, null);
        self::field($step, 'roepnaam_kind', CoreFieldType::TEXT, 'first_name');
        $form->addStep($step);

        self::assertSame([
            'one' => [
                'name' => 'Sam',
            ],
        ], new PersonNameSubmissionListColumn()->columns([
            self::submission($form, 'one', [
                'naam' => 'Parent',
                'roepnaam_kind' => 'Sam',
            ]),
        ], 'en'));
    }

    private static function field(Step $step, string $name, string $type, ?string $role): void
    {
        $field = new Field($name);
        $field->rename($name);
        $field->changeType($type);
        $field->configure($role === null ? [] : [
            'role' => $role,
        ]);
        $step->addStepField(new StepField($step, $field));
    }

    /**
     * @param array<string, mixed> $answers
     */
    private static function submission(Form $form, string $uuid, array $answers): Submission
    {
        $submission = new Submission($form, $uuid);
        $submission->recordAnswers([
            'about' => $answers,
        ], SearchText::none(), AnswerKeys::none());

        return $submission;
    }
}
