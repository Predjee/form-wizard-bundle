<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Symfony\Component\HttpFoundation\UriSigner;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Kernel\Payment\TestPaymentProvider;
use Yiggle\Hive\Tests\Support\Submission\PublishedPages;

final class AfterSendingPageFunctionalTest extends FunctionalTestCase
{
    private const string PATH = '/_hive/form/away';

    public function testFinishedFormSendsTheVisitorToTheChosenPageOnce(): void
    {
        $this->form(PublishedPages::THANKS);

        $this->finish();
        $this->client->followRedirect();

        self::assertResponseRedirects(PublishedPages::THANKS_URL, 303);

        $crawler = $this->client->request('GET', self::PATH);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('button[name$="[finish]"]'));
    }

    public function testInsideTheFormsFrameThePageIsLeftAsAWhole(): void
    {
        $this->form(PublishedPages::THANKS);

        $this->finish();
        $crawler = $this->client->request('GET', self::PATH, server: [
            'HTTP_TURBO_FRAME' => 'hive-frame-away',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame(PublishedPages::THANKS_URL, $crawler->filter('[data-yiggle--hive-bundle--frame-exit-url-value]')->attr('data-yiggle--hive-bundle--frame-exit-url-value'));
    }

    public function testAPageThatIsGoneShowsTheThankYouStepWithoutAButton(): void
    {
        $this->form('removed-page');

        $this->finish();
        $crawler = $this->client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.hive-success-title'));
        self::assertCount(0, $crawler->filter('.hive-success-actions, sulu-link'));
    }

    public function testPaidFormSendsTheVisitorOnOnlyAfterASuccessfulPayment(): void
    {
        $hiveForm = $this->form(PublishedPages::THANKS);
        $this->em->persist(new FormPaymentSettings($hiveForm, new PaymentSettings(paymentMode: PaymentMode::Online, paymentProvider: 'test', fixedAmount: '12.50')));
        $this->em->flush();

        $this->finish();
        self::assertResponseRedirects('https://payments.example/checkout');
        $submission = $this->em->getRepository(Submission::class)->findAll()[0];

        $this->provider()->status = PaymentStatus::Failed;
        $this->client->request('GET', $this->returnUrl($submission->getUuid()));
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('button[name="hive_retry"]');

        $this->provider()->status = PaymentStatus::Completed;
        $this->client->request('GET', $this->returnUrl($submission->getUuid()));
        $this->client->followRedirect();
        self::assertResponseRedirects(PublishedPages::THANKS_URL, 303);
    }

    private function finish(): void
    {
        $crawler = $this->client->request('GET', self::PATH);
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'hive_flow[contact][name]' => 'Ada',
        ]));
    }

    private function form(string $page): Form
    {
        $this->client->disableReboot();
        $hiveForm = new Form('away');
        $hiveForm->rename('Away');
        $hiveForm->showSummaryAfterSending(true);
        $hiveForm->changeMailSettings($hiveForm->getMailSettings()->withDisableAdminMails(true)->withDisableCustomerMails(true));
        $hiveForm->changeCompletionMessages($hiveForm->getCompletionMessages()->withSuccessLink([
            'provider' => 'page',
            'href' => $page,
            'locale' => 'en',
        ]));

        $step = new Step('contact');
        $step->retitle('Contact');
        $hiveForm->addStep($step);
        $field = new Field('contact-name');
        $field->rename('name');
        $field->relabel('Name');
        $field->changeType('text');
        $step->addStepField(new StepField($step, $field));
        $this->em->persist($field);
        $this->em->persist($hiveForm);
        $this->em->flush();

        return $hiveForm;
    }

    private function provider(): TestPaymentProvider
    {
        $provider = self::getContainer()->get(TestPaymentProvider::class);
        self::assertInstanceOf(TestPaymentProvider::class, $provider);

        return $provider;
    }

    private function returnUrl(string $submissionUuid): string
    {
        return new UriSigner('test', 'hive_sig')->sign('http://localhost' . self::PATH . '?' . http_build_query([
            'hive_submission' => $submissionUuid,
            'hive_form_id' => 'away',
        ]), new \DateInterval('PT24H'));
    }
}
