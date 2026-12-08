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
        self::field($step, 'naam', CoreFieldType::TEXT, null);
        self::field($step, 'country', CoreFieldType::COUNTRY, 'first_name');
        $form->addStep($step);

        self::assertSame([], new PersonNameSubmissionListColumn()->columns([
            self::submission($form, 'one', [
                'naam' => 'Anna',
                'country' => 'NL',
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
