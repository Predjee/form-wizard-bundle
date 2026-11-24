<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Domain\Entity\WizardField;
use Yiggle\FormWizardBundle\Domain\Entity\WizardForm;
use Yiggle\FormWizardBundle\Domain\Entity\WizardStep;
use Yiggle\FormWizardBundle\Domain\Entity\WizardStepField;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;

final class RowConditionFunctionalTest extends FunctionalTestCase
{
    public function testRowFieldsAndOptionsCarryTheirRules(): void
    {
        $this->participantsWizard();

        $crawler = $this->client->request('GET', '/_wizard/participants');

        $class = $crawler->filter('[data-yw-condition-row][data-yw-condition-name="class"]')->first();
        self::assertNotNull($class->attr('hidden'));
        self::assertStringContainsString('"step":"@row"', (string) $class->attr('data-yw-condition'));
        self::assertCount(2, $class->filter('[data-yw-option-condition]'));
    }

    public function testClassOfAnotherSchoolIsRejected(): void
    {
        $this->participantsWizard();

        $this->submit([
            'school' => 'a',
            'class' => 'b1',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('not available', (string) $this->client->getResponse()->getContent());
        self::assertSame(0, $this->em->getRepository(WizardSubmission::class)->count([]));
    }

    public function testMatchingClassIsStored(): void
    {
        $this->participantsWizard();

        $this->submit([
            'school' => 'b',
            'class' => 'b1',
        ]);

        self::assertResponseRedirects();
        self::assertSame([[
            'school' => 'b',
            'class' => 'b1',
        ]], array_values($this->submission()['participants']));
    }

    public function testClassIsIgnoredWithoutSchool(): void
    {
        $this->participantsWizard();

        $this->submit([
            'class' => 'a1',
        ]);

        self::assertResponseRedirects();
        self::assertArrayNotHasKey('class', array_values($this->submission()['participants'])[0]);
    }

    /**
     * @param array<string, string> $row
     */
    private function submit(array $row): void
    {
        $crawler = $this->client->request('GET', '/_wizard/participants');
        $values = $crawler->filter('button[name$="[finish]"]')->form()->getPhpValues();
        $values['wizard_flow']['step']['participants'] = [$row];
        $values['wizard_flow']['navigator']['finish'] = '';

        $this->client->request('POST', '/_wizard/participants', $values);
    }

    /**
     * @return array<string, mixed>
     */
    private function submission(): array
    {
        $submissions = $this->em->getRepository(WizardSubmission::class)->findAll();
        self::assertCount(1, $submissions);

        return $submissions[0]->getData()['step'];
    }

    private function participantsWizard(): void
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('participants');
        $wizard->setTitle('Participants');
        $wizard->setPaymentSettings($wizard->getPaymentSettings()->withPaymentMode(PaymentMode::None));
        $step = new WizardStep('step');
        $step->setTitle('Step');
        $wizard->addStep($step);

        $field = new WizardField('participants-field');
        $field->setName('participants');
        $field->setLabel('Participants');
        $field->setType('wizard_repeatable_group');
        $field->setConfig([
            'rowFields' => [
                [
                    'type' => 'choice_with_price',
                    'name' => 'school',
                    'label' => 'School',
                    'options' => [[
                        'label' => 'School A',
                        'value' => 'a',
                    ], [
                        'label' => 'School B',
                        'value' => 'b',
                    ]],
                ],
                [
                    'type' => 'choice_with_price',
                    'name' => 'class',
                    'label' => 'Class',
                    'conditions' => $this->rule('is_filled'),
                    'options' => [
                        [
                            'label' => 'A1',
                            'value' => 'a1',
                            'conditions' => $this->rule('is', 'a'),
                        ],
                        [
                            'label' => 'B1',
                            'value' => 'b1',
                            'conditions' => $this->rule('is', 'b'),
                        ],
                    ],
                ],
            ],
        ]);
        $step->addStepField(new WizardStepField($step, $field));
        $this->em->persist($field);
        $this->em->persist($wizard);
        $this->em->flush();
    }

    /**
     * @return array<string, mixed>
     */
    private function rule(string $operator, ?string $value = null): array
    {
        return [
            'match' => 'all',
            'rules' => [[
                'field' => [
                    'step' => '@row',
                    'name' => 'school',
                ],
                'operator' => $operator,
                'value' => $value,
            ]],
        ];
    }
}
