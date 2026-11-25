<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Application\Condition;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;

final class RowAndOptionConditionsTest extends TestCase
{
    public function testHiddenRowFieldsAndOptionsAreRemovedPerRow(): void
    {
        $data = new ConditionEvaluator()->visibleFields($this->wizard(), [
            'step' => [
                'participants' => [
                    0 => [
                        'school' => 'a',
                        'class' => 'b1',
                        'note' => 'x',
                    ],
                    2 => [
                        'school' => '',
                        'class' => 'a1',
                    ],
                    3 => [
                        'school' => 'b',
                        'class' => 'b1',
                        'forged' => 'y',
                    ],
                ],
            ],
        ])->filter([
            'step' => [
                'participants' => [],
            ],
        ]);

        self::assertSame([
            0 => [
                'school' => 'a',
                'class' => null,
                'note' => 'x',
            ],
            2 => [
                'school' => '',
            ],
            3 => [
                'school' => 'b',
                'class' => 'b1',
            ],
        ], $data['step']['participants']);
    }

    public function testRowVisibilityIsEvaluatedInFieldOrder(): void
    {
        $rowFields = $this->participantsConfig()['rowFields'];

        self::assertSame([
            'school' => true,
            'class' => false,
            'note' => true,
        ], new ConditionEvaluator()->visibleRowFields($rowFields, [
            'school' => '',
        ], []));
    }

    public function testOptionsCanDependOnEarlierStepAnswers(): void
    {
        $config = [
            'options' => [
                [
                    'value' => 'bus',
                    'conditions' => $this->rule('step', 'region', 'is', 'north'),
                ],
                [
                    'value' => 'walk',
                ],
            ],
        ];

        $evaluator = new ConditionEvaluator();

        self::assertSame(['bus'], $evaluator->hiddenOptionValues($config, [
            'step' => [
                'region' => 'south',
            ],
        ]));
        self::assertSame([], $evaluator->hiddenOptionValues($config, [
            'step' => [
                'region' => 'north',
            ],
        ]));
    }

    private function wizard(): WizardForm
    {
        $wizard = new WizardForm('form');
        $step = new WizardStep('step');
        $wizard->addStep($step);
        $field = new WizardField('participants-field');
        $field->setName('participants');
        $field->setType('wizard_repeatable_group');
        $field->setConfig($this->participantsConfig());
        $step->addStepField(new WizardStepField($step, $field));

        return $wizard;
    }

    /**
     * @return array{rowFields: list<array<string, mixed>>}
     */
    private function participantsConfig(): array
    {
        return [
            'rowFields' => [
                [
                    'type' => 'choice_with_price',
                    'name' => 'school',
                    'options' => [[
                        'value' => 'a',
                    ], [
                        'value' => 'b',
                    ]],
                ],
                [
                    'type' => 'choice_with_price',
                    'name' => 'class',
                    'conditions' => $this->rule('@row', 'school', 'is_filled'),
                    'options' => [
                        [
                            'value' => 'a1',
                            'conditions' => $this->rule('@row', 'school', 'is', 'a'),
                        ],
                        [
                            'value' => 'b1',
                            'conditions' => $this->rule('@row', 'school', 'is', 'b'),
                        ],
                    ],
                ],
                [
                    'type' => 'text',
                    'name' => 'note',
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rule(string $step, string $name, string $operator, ?string $value = null): array
    {
        return [
            'match' => 'all',
            'rules' => [[
                'field' => [
                    'step' => $step,
                    'name' => $name,
                ],
                'operator' => $operator,
                'value' => $value,
            ]],
        ];
    }
}
