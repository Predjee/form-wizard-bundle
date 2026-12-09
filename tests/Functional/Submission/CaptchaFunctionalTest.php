<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Submission\Domain\Event\WizardSubmissionCompletedEvent;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;
use Yiggle\Hive\Tests\Fixtures\Captcha\FakeCaptchaVerifier;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Kernel\CaptchaTestKernel;

final class CaptchaFunctionalTest extends FunctionalTestCase
{
    private const string URL = '/test-wizard/wizard-captcha';

    private int $completed = 0;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
        $this->createWizard();

        /** @var EventDispatcherInterface $events */
        $events = static::getContainer()->get('event_dispatcher');
        $events->addListener(WizardSubmissionCompletedEvent::class, function (): void {
            ++$this->completed;
        });
    }

    public function testFailedCaptchaKeepsTheAnswersAndStoresNothing(): void
    {
        $crawler = $this->finish($this->open(), 'robot');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('body', 'Please confirm that you are not a robot');
        self::assertSame('Ada', $crawler->filter('input[name="wizard_flow[step-contact][name]"]')->attr('value'));
        self::assertSame(0, $this->em->getRepository(WizardSubmission::class)->count([]));
        self::assertSame(0, $this->completed);
    }

    public function testRetryWithAPassingCaptchaStoresOneSubmission(): void
    {
        $crawler = $this->finish($this->open(), 'robot');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->finish($crawler, FakeCaptchaVerifier::VALID_TOKEN);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame(1, $this->em->getRepository(WizardSubmission::class)->count([]));
        self::assertSame(1, $this->completed);
    }

    public function testMissingCaptchaAnswerStoresNothing(): void
    {
        $this->finish($this->open(), '');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(0, $this->em->getRepository(WizardSubmission::class)->count([]));
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return CaptchaTestKernel::class;
    }

    private function open(): Crawler
    {
        $crawler = $this->client->request('GET', self::URL);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('input[name="' . FakeCaptchaVerifier::FIELD . '"]'));

        return $crawler;
    }

    private function finish(Crawler $page, string $token): Crawler
    {
        return $this->client->submit($page->filter('button[name$="[finish]"]')->form([
            'wizard_flow[step-contact][name]' => 'Ada',
            FakeCaptchaVerifier::FIELD => $token,
        ]));
    }

    private function createWizard(): void
    {
        $wizard = new WizardForm('wizard-captcha');
        $wizard->setTitle('Captcha wizard');
        $wizard->setCaptchaEnabled(true);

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
