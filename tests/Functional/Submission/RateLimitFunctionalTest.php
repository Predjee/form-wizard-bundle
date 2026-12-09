<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Kernel\RateLimitTestKernel;

final class RateLimitFunctionalTest extends FunctionalTestCase
{
    private const string RATE_LIMITED = 'Too many submissions were sent from this connection';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();

        // The counters live in the application cache, which outlives a single test.
        /** @var CacheItemPoolInterface $cache */
        $cache = static::getContainer()->get('cache.app');
        $cache->clear();

        $this->createWizard('wizard-first');
        $this->createWizard('wizard-second');
    }

    public function testFinishingWithinTheLimitStoresTheSubmission(): void
    {
        $this->complete('wizard-first');

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame(1, $this->submissions());
    }

    public function testFinishingOverTheLimitIsRefusedAndStoresNothing(): void
    {
        $lastStep = $this->next($this->open('wizard-second'), 'wizard-second');
        $this->complete('wizard-first');
        self::assertSame(RateLimitTestKernel::MAX_COMPLETIONS, $this->submissions());

        $this->finish($lastStep, 'wizard-second');

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertSelectorTextContains('[data-yw-error-summary]', self::RATE_LIMITED);
        self::assertSame(RateLimitTestKernel::MAX_COMPLETIONS, $this->submissions());
    }

    public function testAStepIsNotProcessedOnceTheLimitIsReached(): void
    {
        $this->complete('wizard-first');

        $crawler = $this->next($this->open('wizard-second'), 'wizard-second');

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertSelectorTextContains('[data-yw-error-summary]', self::RATE_LIMITED);
        self::assertCount(1, $crawler->filter('input[name="' . self::fieldName('wizard-second', 'contact', 'name') . '"]'));
        self::assertCount(0, $crawler->filter('[name="' . self::fieldName('wizard-second', 'details', 'comment') . '"]'));
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return RateLimitTestKernel::class;
    }

    private function complete(string $wizard): void
    {
        $lastStep = $this->next($this->open($wizard), $wizard);
        self::assertResponseIsSuccessful();

        $this->finish($lastStep, $wizard);
    }

    private function finish(Crawler $lastStep, string $wizard): void
    {
        $this->client->submit($lastStep->filter('button[name$="[finish]"]')->form([
            self::fieldName($wizard, 'details', 'comment') => 'Hello',
        ]));
    }

    private function open(string $wizard): Crawler
    {
        $crawler = $this->client->request('GET', '/test-wizard/' . $wizard);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function next(Crawler $firstStep, string $wizard): Crawler
    {
        return $this->client->submit($firstStep->filter('button[name$="[next]"]')->form([
            self::fieldName($wizard, 'contact', 'name') => 'Ada',
        ]));
    }

    private static function fieldName(string $wizard, string $step, string $field): string
    {
        return 'wizard_flow[' . $wizard . '-' . $step . '][' . $field . ']';
    }

    private function submissions(): int
    {
        return $this->em->getRepository(WizardSubmission::class)->count([]);
    }

    private function createWizard(string $uuid): void
    {
        $wizard = new WizardForm($uuid);
        $wizard->setTitle('Rate limit ' . $uuid);

        $contact = new WizardStep($uuid . '-contact');
        $contact->setTitle('Contact');
        $contact->setPosition(0);
        $wizard->addStep($contact);
        $this->addTextField($contact, $uuid . '-name', 'name', 'Name');

        $details = new WizardStep($uuid . '-details');
        $details->setTitle('Details');
        $details->setPosition(1);
        $wizard->addStep($details);
        $this->addTextField($details, $uuid . '-comment', 'comment', 'Comment');

        $this->em->persist($wizard);
        $this->em->flush();
    }

    private function addTextField(WizardStep $step, string $uuid, string $name, string $label): void
    {
        $field = new WizardField($uuid);
        $field->setName($name);
        $field->setLabel($label);
        $field->setType('text');
        $step->addStepField(new WizardStepField($step, $field, $uuid . '-step-field'));
        $this->em->persist($field);
    }
}
