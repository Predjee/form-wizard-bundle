<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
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

final class ThankYouAnswersFunctionalTest extends FunctionalTestCase
{
    private const string PATH = '/_hive/form/walk';

    public function testFreeFormShowsTheAnswersPerStepWithoutAReceipt(): void
    {
        $this->walkForm(showSummary: true);

        $this->fillIn();
        $crawler = $this->client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSame(['Participant', 'Walk'], $crawler->filter('.hive-answers-step-title')->each(static fn (Crawler $title): string => trim($title->text())));
        self::assertSame([
            'Name' => 'Ada Lovelace',
            'Email' => 'ada@example.test',
            'Distance' => '10 km',
            'Bringing a dog' => 'Yes',
        ], $this->answers($crawler));
        self::assertCount(0, $crawler->filter('.hive-success-summary'));
    }

    public function testPaidFormShowsTheAnswersAboveTheReceipt(): void
    {
        $hiveForm = $this->walkForm(showSummary: true);
        $this->em->persist(new FormPaymentSettings($hiveForm, new PaymentSettings(paymentMode: PaymentMode::Online, paymentProvider: 'test', fixedAmount: '12.50')));
        $this->em->flush();

        $this->fillIn();
        self::assertResponseRedirects('https://payments.example/checkout');
        $this->provider()->status = PaymentStatus::Completed;
        $submission = $this->em->getRepository(Submission::class)->findAll()[0];
        $this->client->request('GET', $this->returnUrl($submission->getUuid()));
        $crawler = $this->client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSame('Ada Lovelace', $this->answers($crawler)['Name'] ?? null);
        self::assertCount(1, $crawler->filter('.hive-answers + .hive-success-summary .hive-receipt'));
    }

    public function testNothingIsRepeatedWithTheSummaryOff(): void
    {
        $this->walkForm(showSummary: false);

        $this->fillIn();
        $crawler = $this->client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.hive-success-title'));
        self::assertCount(0, $crawler->filter('.hive-answers'));
    }

    private function fillIn(): void
    {
        $crawler = $this->client->request('GET', self::PATH);
        $crawler = $this->client->submit($crawler->filter('button[name$="[next]"]')->form([
            'hive_flow[participant][name]' => 'Ada Lovelace',
            'hive_flow[participant][email]' => 'ada@example.test',
        ]));
        $form = $crawler->filter('button[name$="[finish]"]')->form([
            'hive_flow[walk][distance]' => '10 km',
        ]);
        $dog = $form['hive_flow[walk][dog]'];
        self::assertInstanceOf(ChoiceFormField::class, $dog);
        $dog->tick();
        $this->client->submit($form);
    }

    /**
     * @return array<string, string>
     */
    private function answers(Crawler $crawler): array
    {
        $answers = [];
        $crawler->filter('.hive-answers-row')->each(static function (Crawler $row) use (&$answers): void {
            $answers[trim($row->filter('dt')->text())] = trim($row->filter('dd')->text());
        });

        return $answers;
    }

    private function walkForm(bool $showSummary): Form
    {
        $this->client->disableReboot();
        $hiveForm = new Form('walk');
        $hiveForm->rename('Walk');
        $hiveForm->showSummaryAfterSending($showSummary);
        $hiveForm->changeMailSettings($hiveForm->getMailSettings()->withDisableAdminMails(true)->withDisableCustomerMails(true));

        $participant = $this->step($hiveForm, 'participant', 'Participant', 0);
        $this->field($participant, 'name', 'Name', 'text', 0);
        $this->field($participant, 'email', 'Email', 'email', 1);
        $this->field($participant, 'intro', 'About the walk', 'content_block', 2, [
            'content' => '<p>Four evenings</p>',
        ]);
        $walk = $this->step($hiveForm, 'walk', 'Walk', 1);
        $this->field($walk, 'distance', 'Distance', 'text', 0);
        $this->field($walk, 'dog', 'Bringing a dog', 'checkbox', 1);
        $this->field($walk, 'remarks', 'Remarks', 'textarea', 2);

        $this->em->persist($hiveForm);
        $this->em->flush();

        return $hiveForm;
    }

    private function step(Form $hiveForm, string $uuid, string $title, int $position): Step
    {
        $step = new Step($uuid);
        $step->retitle($title);
        $step->placeAt($position);
        $hiveForm->addStep($step);

        return $step;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function field(Step $step, string $name, string $label, string $type, int $position, array $config = []): void
    {
        $field = new Field($step->getUuid() . '-' . $name);
        $field->rename($name);
        $field->relabel($label);
        $field->changeType($type);
        $field->configure($config);
        $link = new StepField($step, $field);
        $link->placeAt($position);
        $step->addStepField($link);
        $this->em->persist($field);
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
            'hive_form_id' => 'walk',
        ]), new \DateInterval('PT24H'));
    }
}
