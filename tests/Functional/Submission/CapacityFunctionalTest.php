<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

final class CapacityFunctionalTest extends FunctionalTestCase
{
    public function testClosedFormShowsItsMessageInsteadOfTheForm(): void
    {
        $this->persistForm('wizard-closed', '<p>See you next year!</p>');

        $crawler = $this->client->request('GET', '/test-wizard/wizard-closed');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Registration is closed', $crawler->filter('[role="status"]')->text());
        self::assertStringContainsString('See you next year!', $crawler->filter('[role="status"]')->text());
        self::assertCount(0, $crawler->filter('form'));
    }

    public function testClosedFormWithoutMessageFallsBackToTheDefaultText(): void
    {
        $this->persistForm('wizard-closed-default', null);

        $crawler = $this->client->request('GET', '/test-wizard/wizard-closed-default');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('You can no longer register for this.', $crawler->filter('[role="status"]')->text());
    }

    private function persistForm(string $uuid, ?string $message): void
    {
        $wizard = new WizardForm($uuid);
        $wizard->setTitle('Registration');
        $wizard->setAvailabilitySettings($wizard->getAvailabilitySettings()->withOpenUntil(new \DateTimeImmutable('-1 hour')));
        $wizard->setAvailabilitySettings($wizard->getAvailabilitySettings()->withClosedMessage($message));

        $this->em->persist($wizard);
        $this->em->flush();
    }
}
