<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

final class RepeatableGroupLimitFunctionalTest extends FunctionalTestCase
{
    public function testManipulatedPostCannotExceedMaximumRows(): void
    {
        $this->client->disableReboot();

        $wizard = new WizardForm('wizard-repeatable-limit');
        $wizard->setTitle('Registration');

        $step = new WizardStep('step-participants');
        $step->setTitle('Participants');
        $wizard->addStep($step);

        $field = new WizardField('field-participants');
        $field->setName('participants');
        $field->setLabel('Participants');
        $field->setType('wizard_repeatable_group');
        $field->setConfig([
            'maxRows' => 2,
            'rowFields' => [
                [
                    'type' => 'text',
                    'name' => 'name',
                    'label' => 'Name',
                ],
            ],
        ]);

        $stepField = new WizardStepField($step, $field, 'step-field-participants');
        $step->addStepField($stepField);

        $this->em->persist($field);
        $this->em->persist($wizard);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/test-wizard/wizard-repeatable-limit');
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('button[name$="[finish]"]')->form();
        $values = $form->getPhpValues();
        $values['wizard_flow']['step-participants']['participants'] = [
            [
                'name' => 'Ada',
            ],
            [
                'name' => 'Grace',
            ],
            [
                'name' => 'Linus',
            ],
        ];

        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('Add no more than 2 rows.', (string) $this->client->getResponse()->getContent());
    }
}
