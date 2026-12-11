<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class RepeatableGroupLimitFunctionalTest extends FunctionalTestCase
{
    public function testManipulatedPostCannotExceedMaximumRows(): void
    {
        $this->client->disableReboot();

        $hiveForm = new Form('wizard-repeatable-limit');
        $hiveForm->rename('Registration');

        $step = new Step('step-participants');
        $step->retitle('Participants');
        $hiveForm->addStep($step);

        $field = new Field('field-participants');
        $field->rename('participants');
        $field->relabel('Participants');
        $field->changeType('repeatable_group');
        $field->configure([
            'maxRows' => 2,
            'rowFields' => [
                [
                    'type' => 'text',
                    'name' => 'name',
                    'label' => 'Name',
                ],
            ],
        ]);

        $stepField = new StepField($step, $field, 'step-field-participants');
        $step->addStepField($stepField);

        $this->em->persist($field);
        $this->em->persist($hiveForm);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/test-wizard/wizard-repeatable-limit');
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('button[name$="[finish]"]')->form();
        $values = $form->getPhpValues();
        $values['hive_flow']['step-participants']['participants'] = [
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
