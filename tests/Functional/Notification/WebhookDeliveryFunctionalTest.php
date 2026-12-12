<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Notification;

use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Translation\LocaleSwitcher;
use Yiggle\Hive\Form\Application\Locale\FormLocale;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Form\Domain\Webhook\Webhook;
use Yiggle\Hive\Form\Domain\Webhook\WebhookEvent;
use Yiggle\Hive\Notification\Application\Webhook\Delivery\WebhookSender;
use Yiggle\Hive\Notification\Application\Webhook\Message\SendWebhook;
use Yiggle\Hive\Notification\Application\Webhook\MessageHandler\SendWebhookHandler;
use Yiggle\Hive\Notification\Application\Webhook\Payload\WebhookPayloadBuilder;
use Yiggle\Hive\Notification\Domain\Model\WebhookAttempt;
use Yiggle\Hive\Notification\Infrastructure\Webhook\Doctrine\WebhookAttemptRepository;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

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
        self::assertSame('submission.completed', $headers['x-hive-event']);
        $deliveryId = hash('sha256', 'submission|hook|submission.completed');
        self::assertSame($deliveryId, $headers['x-hive-delivery']);

        $body = $options['body'];
        self::assertIsString($body);
        self::assertSame(1, preg_match('/^t=(\d+),v1=[0-9a-f]{64}$/', $headers['x-hive-signature'], $match));
        self::assertSame(WebhookSender::sign(self::SECRET, (int) $match[1], $body), $headers['x-hive-signature']);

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
        self::assertSame('submission', $payload['submission']['id']);
        self::assertMatchesRegularExpression('/^[2-9A-Z]{4}-[2-9A-Z]{4}$/', $payload['submission']['reference']);
        self::assertSame([[
            'step' => 'form-step',
            'name' => 'name',
            'label' => 'Your name',
            'type' => 'text',
            'value' => 'Ada',
            'display' => 'Ada',
        ]], $payload['answers']);
        self::assertIsArray($payload['receipt']);
        self::assertArrayHasKey('totalMinor', $payload['receipt']);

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
        $this->em->getRepository(Form::class)->find('form')?->connectWebhooks([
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
        /** @var SubmissionRepositoryInterface $submissions */
        $submissions = $container->get(SubmissionRepositoryInterface::class);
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
        $form = new Form('form');
        $form->rename('Webhook form');
        $form->changeMailSettings($form->getMailSettings()->withDisableAdminMails(true));
        $form->changeMailSettings($form->getMailSettings()->withDisableCustomerMails(true));
        $form->connectWebhooks([new Webhook('hook', $url, [WebhookEvent::Created, WebhookEvent::Completed], self::SECRET)]);
        $step = new Step('form-step');
        $step->retitle('Step');
        $form->addStep($step);
        $field = new Field('form-field');
        $field->rename('name');
        $field->relabel('Your name');
        $field->changeType('text');
        $step->addStepField(new StepField($step, $field, 'form-link'));

        $submission = new Submission($form, 'submission');
        $submission->recordAnswers([
            'form-step' => [
                'name' => 'Ada',
            ],
        ], SearchText::none(), AnswerKeys::none());

        $this->em->persist($field);
        $this->em->persist($form);
        $this->em->persist($submission);
        $this->em->flush();
    }
}
