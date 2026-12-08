<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Application\Admin;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Submission\Application\Admin\PersonNameSubmissionListColumn;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;

final class PersonNameSubmissionListColumnTest extends TestCase
{
    public function testTheNameJoinsFirstAndLastNameInThatOrder(): void
    {
        $form = new WizardForm('form');
        $step = new WizardStep('about');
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
        $form = new WizardForm('form');
        $step = new WizardStep('about');
        self::field($step, 'city', CoreFieldType::TEXT, null);
        self::field($step, 'country', CoreFieldType::COUNTRY, 'first_name');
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
        $form = new WizardForm('form');
        $step = new WizardStep('about');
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
        $form = new WizardForm('form');
        $step = new WizardStep('about');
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
        $form = new WizardForm('form');
        $step = new WizardStep('about');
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

    private static function field(WizardStep $step, string $name, string $type, ?string $role): void
    {
        $field = new WizardField($name);
        $field->setName($name);
        $field->setType($type);
        $field->setConfig($role === null ? [] : [
            'role' => $role,
        ]);
        $step->addStepField(new WizardStepField($step, $field));
    }

    /**
     * @param array<string, mixed> $answers
     */
    private static function submission(WizardForm $form, string $uuid, array $answers): WizardSubmission
    {
        $submission = new WizardSubmission($uuid);
        $submission->setForm($form);
        $submission->setData([
            'about' => $answers,
        ]);

        return $submission;
    }
}
