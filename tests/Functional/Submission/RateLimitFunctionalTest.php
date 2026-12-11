<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Submission\Domain\Model\Submission;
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
        self::assertSelectorTextContains('[data-hive-error-summary]', self::RATE_LIMITED);
        self::assertSame(RateLimitTestKernel::MAX_COMPLETIONS, $this->submissions());
    }

    public function testAStepIsNotProcessedOnceTheLimitIsReached(): void
    {
        $this->complete('wizard-first');

        $crawler = $this->next($this->open('wizard-second'), 'wizard-second');

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertSelectorTextContains('[data-hive-error-summary]', self::RATE_LIMITED);
        self::assertCount(1, $crawler->filter('input[name="' . self::fieldName('wizard-second', 'contact', 'name') . '"]'));
        self::assertCount(0, $crawler->filter('[name="' . self::fieldName('wizard-second', 'details', 'comment') . '"]'));
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return RateLimitTestKernel::class;
    }

    private function complete(string $hiveForm): void
    {
        $lastStep = $this->next($this->open($hiveForm), $hiveForm);
        self::assertResponseIsSuccessful();

        $this->finish($lastStep, $hiveForm);
    }

    private function finish(Crawler $lastStep, string $hiveForm): void
    {
        $this->client->submit($lastStep->filter('button[name$="[finish]"]')->form([
            self::fieldName($hiveForm, 'details', 'comment') => 'Hello',
        ]));
    }

    private function open(string $hiveForm): Crawler
    {
        $crawler = $this->client->request('GET', '/test-wizard/' . $hiveForm);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function next(Crawler $firstStep, string $hiveForm): Crawler
    {
        return $this->client->submit($firstStep->filter('button[name$="[next]"]')->form([
            self::fieldName($hiveForm, 'contact', 'name') => 'Ada',
        ]));
    }

    private static function fieldName(string $hiveForm, string $step, string $field): string
    {
        return 'hive_flow[' . $hiveForm . '-' . $step . '][' . $field . ']';
    }

    private function submissions(): int
    {
        return $this->em->getRepository(Submission::class)->count([]);
    }

    private function createWizard(string $uuid): void
    {
        $hiveForm = new Form($uuid);
        $hiveForm->rename('Rate limit ' . $uuid);

        $contact = new Step($uuid . '-contact');
        $contact->retitle('Contact');
        $contact->placeAt(0);
        $hiveForm->addStep($contact);
        $this->addTextField($contact, $uuid . '-name', 'name', 'Name');

        $details = new Step($uuid . '-details');
        $details->retitle('Details');
        $details->placeAt(1);
        $hiveForm->addStep($details);
        $this->addTextField($details, $uuid . '-comment', 'comment', 'Comment');

        $this->em->persist($hiveForm);
        $this->em->flush();
    }

    private function addTextField(Step $step, string $uuid, string $name, string $label): void
    {
        $field = new Field($uuid);
        $field->rename($name);
        $field->relabel($label);
        $field->changeType('text');
        $step->addStepField(new StepField($step, $field, $uuid . '-step-field'));
        $this->em->persist($field);
    }
}
