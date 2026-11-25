<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Submission\UserInterface\Security\SpamGuard;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

/**
 * The time check and rate limits are off in the test kernel; SpamGuardTest covers them.
 */
final class SpamProtectionFunctionalTest extends FunctionalTestCase
{
    public function testHoneypotIsRenderedHidden(): void
    {
        $this->createWizard();

        $crawler = $this->client->request('GET', '/test-wizard/wizard-spam');

        self::assertResponseIsSuccessful();
        $honeypot = $crawler->filter('input[name="wizard_flow[' . SpamGuard::HONEYPOT . ']"]');
        self::assertCount(1, $honeypot);
        self::assertSame('-1', $honeypot->attr('tabindex'));
    }

    public function testFilledHoneypotLooksSuccessfulButStoresNothing(): void
    {
        $this->finish('https://spam.example');

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame(0, $this->em->getRepository(WizardSubmission::class)->count([]));
    }

    public function testEmptyHoneypotStoresTheSubmission(): void
    {
        $this->finish('');

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame(1, $this->em->getRepository(WizardSubmission::class)->count([]));
    }

    private function finish(string $honeypot): void
    {
        $this->client->disableReboot();
        $this->createWizard();

        $crawler = $this->client->request('GET', '/test-wizard/wizard-spam');
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('button[name$="[finish]"]')->form([
            'wizard_flow[step-contact][name]' => 'Ada',
            'wizard_flow[' . SpamGuard::HONEYPOT . ']' => $honeypot,
        ]);
        $this->client->submit($form);
    }

    private function createWizard(): void
    {
        $wizard = new WizardForm('wizard-spam');
        $wizard->setTitle('Spam wizard');

        $step = new WizardStep('step-contact');
        $step->setTitle('Contact');
        $wizard->addStep($step);

        $field = new WizardField('field-name');
        $field->setName('name');
        $field->setLabel('Name');
        $field->setType('text');
        $step->addStepField(new WizardStepField($step, $field, 'step-field-name'));

        $this->em->persist($field);
        $this->em->persist($wizard);
        $this->em->flush();
    }
}
