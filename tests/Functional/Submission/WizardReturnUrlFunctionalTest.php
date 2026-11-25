<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

final class WizardReturnUrlFunctionalTest extends FunctionalTestCase
{
    public function testExternalReturnUrlRedirectsBackToTheWizardAfterCompletion(): void
    {
        $this->client->disableReboot();

        $wizard = new WizardForm('wizard-return-url');
        $wizard->setTitle('Test wizard');

        $step = new WizardStep('step-contact');
        $step->setTitle('Contact');
        $wizard->addStep($step);

        $field = new WizardField('field-name');
        $field->setName('name');
        $field->setLabel('Name');
        $field->setType('text');

        $stepField = new WizardStepField($step, $field, 'step-field-name');
        $step->addStepField($stepField);

        $this->em->persist($field);
        $this->em->persist($wizard);
        $this->em->flush();

        $crawler = $this->client->request(
            'GET',
            '/test-wizard/wizard-return-url?return_to=https%3A%2F%2Fevil.tld%2Fphishing'
        );

        self::assertResponseIsSuccessful();
        $form = $crawler->filter('button[name$="[finish]"]')->form([
            'wizard_flow[step-contact][name]' => 'Ada',
        ]);

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertResponseRedirects('http://localhost/test-wizard/wizard-return-url');
    }
}
