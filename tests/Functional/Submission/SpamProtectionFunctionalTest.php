<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\UserInterface\Security\SpamGuard;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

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
        self::assertSame(0, $this->em->getRepository(Submission::class)->count([]));
    }

    public function testEmptyHoneypotStoresTheSubmission(): void
    {
        $this->finish('');

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame(1, $this->em->getRepository(Submission::class)->count([]));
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
        $wizard = new Form('wizard-spam');
        $wizard->setTitle('Spam wizard');

        $step = new Step('step-contact');
        $step->setTitle('Contact');
        $wizard->addStep($step);

        $field = new Field('field-name');
        $field->setName('name');
        $field->setLabel('Name');
        $field->setType('text');
        $step->addStepField(new StepField($step, $field, 'step-field-name'));

        $this->em->persist($field);
        $this->em->persist($wizard);
        $this->em->flush();
    }
}
