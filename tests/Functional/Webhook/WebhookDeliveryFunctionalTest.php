<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Webhook;

use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Translation\LocaleSwitcher;
use Yiggle\FormWizardBundle\Form\Application\Locale\FormLocale;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\Webhook;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookEvent;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Webhook\Application\Delivery\WebhookSender;
use Yiggle\FormWizardBundle\Webhook\Application\Message\SendWebhook;
use Yiggle\FormWizardBundle\Webhook\Application\MessageHandler\SendWebhookHandler;
use Yiggle\FormWizardBundle\Webhook\Application\Payload\WebhookPayloadBuilder;
use Yiggle\FormWizardBundle\Webhook\Domain\Model\WebhookAttempt;
use Yiggle\FormWizardBundle\Webhook\Infrastructure\Doctrine\WebhookAttemptRepository;

final class WebhookDeliveryFunctionalTest extends FunctionalTestCase
{
    private const string URL = 'https://93.184.215.14/hook';

    private const string SECRET = 'webhook-secret';

    /**
     * @var list<array{method: string, url: string, options: array<string, mixed>}>
     */
    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->persistSubmission(self::URL);
    }

    public function testPostsSignedPayloadAndRecordsAttempt(): void
    {
        $this->handler(new MockResponse('ok', [
            'http_code' => 204,
        ]))(new SendWebhook('submission', 'hook', 'submission.completed'));

        self::assertCount(1, $this->requests);
        ['method' => $method, 'url' => $url, 'options' => $options] = $this->requests[0];
        self::assertSame('POST', $method);
        self::assertSame(self::URL, $url);

        $headers = $this->headers($options);
        self::assertSame('application/json', $headers['content-type']);
        self::assertSame('submission.completed', $headers['x-form-wizard-event']);
        $deliveryId = hash('sha256', 'submission|hook|submission.completed');
        self::assertSame($deliveryId, $headers['x-form-wizard-delivery']);

        $body = $options['body'];
        self::assertIsString($body);
        self::assertSame(1, preg_match('/^t=(\d+),v1=[0-9a-f]{64}$/', $headers['x-form-wizard-signature'], $match));
        self::assertSame(WebhookSender::sign(self::SECRET, (int) $match[1], $body), $headers['x-form-wizard-signature']);

        /** @var array<string, mixed> $payload */
        $payload = json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame(WebhookPayloadBuilder::VERSION, $payload['version']);
        self::assertSame($deliveryId, $payload['id']);
        self::assertSame('submission.completed', $payload['event']);
        self::assertSame([
            'id' => 'form',
            'title' => 'Webhook form',
        ], $payload['form']);
        self::assertIsArray($payload['submission']);
        self::assertSame('submission', $payload['submission']['reference']);
        self::assertSame([[
            'step' => 'form-step',
            'name' => 'name',
            'label' => 'Your name',
            'type' => 'text',
            'value' => 'Ada',
            'display' => 'Ada',
        ]], $payload['answers']);
        self::assertIsArray($payload['receipt']);
        self::assertArrayHasKey('totalCents', $payload['receipt']);

        [$attempt] = $this->attempts();
        self::assertSame(204, $attempt->getStatusCode());
        self::assertNull($attempt->getError());
        self::assertSame('hook', $attempt->getWebhookId());
    }

    public function testErrorStatusIsRecordedAndThrownForRetry(): void
    {
        try {
            $this->handler(new MockResponse('nope', [
                'http_code' => 500,
            ]))(new SendWebhook('submission', 'hook', 'submission.created'));
            self::fail('A failed delivery must throw so Messenger retries it.');
        } catch (\RuntimeException $exception) {
            self::assertNotInstanceOf(UnrecoverableMessageHandlingException::class, $exception);
        }

        [$attempt] = $this->attempts();
        self::assertSame(500, $attempt->getStatusCode());
        self::assertSame('The receiver answered 500.', $attempt->getError());
    }

    public function testTransportErrorIsRecordedAndThrownForRetry(): void
    {
        $handler = $this->handler(static fn (): never => throw new TransportException('Connection refused'));

        try {
            $handler(new SendWebhook('submission', 'hook', 'submission.created'));
            self::fail('A failed delivery must throw so Messenger retries it.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('Connection refused', $exception->getMessage());
        }

        [$attempt] = $this->attempts();
        self::assertNull($attempt->getStatusCode());
        self::assertStringContainsString('Connection refused', (string) $attempt->getError());
    }

    public function testDisallowedUrlIsNotSentAndNotRetried(): void
    {
        $this->em->getRepository(WizardForm::class)->find('form')?->setWebhooks([
            new Webhook('hook', 'https://192.168.1.10/hook', [WebhookEvent::Completed], self::SECRET),
        ]);
        $this->em->flush();

        try {
            $this->handler(new MockResponse('ok'))(new SendWebhook('submission', 'hook', 'submission.completed'));
            self::fail('A disallowed URL must not be retried.');
        } catch (UnrecoverableMessageHandlingException) {
        }

        self::assertSame([], $this->requests);
        [$attempt] = $this->attempts();
        self::assertNotNull($attempt->getError());
    }

    public function testMissingSubmissionWebhookOrEventIsIgnored(): void
    {
        $handler = $this->handler(new MockResponse('ok'));
        $handler(new SendWebhook('gone', 'hook', 'submission.completed'));
        $handler(new SendWebhook('submission', 'removed', 'submission.completed'));
        $handler(new SendWebhook('submission', 'hook', 'submission.unknown'));

        self::assertSame([], $this->requests);
        self::assertSame([], $this->attempts());
    }

    public function testOnlyTheMostRecentAttemptsAreKept(): void
    {
        $handler = $this->handler(new MockResponse('ok'));
        for ($i = 0; $i < WebhookAttemptRepository::KEEP + 3; ++$i) {
            $handler(new SendWebhook('submission', 'hook', 'submission.completed'));
        }

        self::assertCount(WebhookAttemptRepository::KEEP + 3, $this->requests);
        self::assertCount(WebhookAttemptRepository::KEEP, $this->em->getRepository(WebhookAttempt::class)->findAll());
    }

    /**
     * @param MockResponse|callable(): never $response
     */
    private function handler(MockResponse|callable $response): SendWebhookHandler
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($response): MockResponse {
            $this->requests[] = [
                'method' => $method,
                'url' => $url,
                'options' => $options,
            ];

            return $response instanceof MockResponse ? $response : $response();
        });

        $container = static::getContainer();
        /** @var WizardSubmissionRepositoryInterface $submissions */
        $submissions = $container->get(WizardSubmissionRepositoryInterface::class);
        /** @var WebhookPayloadBuilder $payloads */
        $payloads = $container->get(WebhookPayloadBuilder::class);
        /** @var WebhookAttemptRepository $attempts */
        $attempts = $container->get(WebhookAttemptRepository::class);

        return new SendWebhookHandler(new WebhookSender($client), $submissions, $payloads, $attempts, new FormLocale(new LocaleSwitcher('en', []), 'en'));
    }

    /**
     * @return list<WebhookAttempt>
     */
    private function attempts(): array
    {
        /** @var WebhookAttemptRepository $attempts */
        $attempts = static::getContainer()->get(WebhookAttemptRepository::class);

        return $attempts->latestForForm('form');
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, string>
     */
    private function headers(array $options): array
    {
        $headers = [];
        foreach (\is_array($options['headers'] ?? null) ? $options['headers'] : [] as $line) {
            if (\is_string($line) && str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower($name)] = trim($value);
            }
        }

        return $headers;
    }

    private function persistSubmission(string $url): void
    {
        $form = new WizardForm('form');
        $form->setTitle('Webhook form');
        $form->setMailSettings($form->getMailSettings()->withDisableAdminMails(true));
        $form->setMailSettings($form->getMailSettings()->withDisableCustomerMails(true));
        $form->setWebhooks([new Webhook('hook', $url, [WebhookEvent::Created, WebhookEvent::Completed], self::SECRET)]);
        $step = new WizardStep('form-step');
        $step->setTitle('Step');
        $form->addStep($step);
        $field = new WizardField('form-field');
        $field->setName('name');
        $field->setLabel('Your name');
        $field->setType('text');
        $step->addStepField(new WizardStepField($step, $field, 'form-link'));

        $submission = new WizardSubmission('submission');
        $submission->setForm($form);
        $submission->setData([
            'form-step' => [
                'name' => 'Ada',
            ],
        ]);

        $this->em->persist($field);
        $this->em->persist($form);
        $this->em->persist($submission);
        $this->em->flush();
    }
}
