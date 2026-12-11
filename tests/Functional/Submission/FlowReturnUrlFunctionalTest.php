<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class FlowReturnUrlFunctionalTest extends FunctionalTestCase
{
    public function testExternalReturnUrlRedirectsBackToTheWizardAfterCompletion(): void
    {
        $this->client->disableReboot();

        $hiveForm = new Form('wizard-return-url');
        $hiveForm->rename('Test wizard');

        $step = new Step('step-contact');
        $step->retitle('Contact');
        $hiveForm->addStep($step);

        $field = new Field('field-name');
        $field->rename('name');
        $field->relabel('Name');
        $field->changeType('text');

        $stepField = new StepField($step, $field, 'step-field-name');
        $step->addStepField($stepField);

        $this->em->persist($field);
        $this->em->persist($hiveForm);
        $this->em->flush();

        $crawler = $this->client->request(
            'GET',
            '/test-wizard/wizard-return-url?return_to=https%3A%2F%2Fevil.tld%2Fphishing'
        );

        self::assertResponseIsSuccessful();
        $form = $crawler->filter('button[name$="[finish]"]')->form([
            'hive_flow[step-contact][name]' => 'Ada',
        ]);

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertResponseRedirects('http://localhost/test-wizard/wizard-return-url');
    }
}
