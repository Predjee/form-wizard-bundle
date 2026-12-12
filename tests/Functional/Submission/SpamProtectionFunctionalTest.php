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
        $honeypot = $crawler->filter('input[name="hive_flow[' . SpamGuard::HONEYPOT . ']"]');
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
            'hive_flow[step-contact][name]' => 'Ada',
            'hive_flow[' . SpamGuard::HONEYPOT . ']' => $honeypot,
        ]);
        $this->client->submit($form);
    }

    private function createWizard(): void
    {
        $hiveForm = new Form('wizard-spam');
        $hiveForm->rename('Spam wizard');

        $step = new Step('step-contact');
        $step->retitle('Contact');
        $hiveForm->addStep($step);

        $field = new Field('field-name');
        $field->rename('name');
        $field->relabel('Name');
        $field->changeType('text');
        $step->addStepField(new StepField($step, $field, 'step-field-name'));

        $this->em->persist($field);
        $this->em->persist($hiveForm);
        $this->em->flush();
    }
}
