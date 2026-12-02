<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Webhook;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\Webhook;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookEvent;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Security\TestSecurityChecker;
use Yiggle\FormWizardBundle\Webhook\Application\Admin\WebhookAdminKeys;
use Yiggle\FormWizardBundle\Webhook\Application\Delivery\WebhookSender;
use Yiggle\FormWizardBundle\Webhook\Domain\Model\WebhookAttempt;
use Yiggle\FormWizardBundle\Webhook\Infrastructure\Doctrine\WebhookAttemptRepository;
use Yiggle\FormWizardBundle\Webhook\Infrastructure\Sulu\Settings\WebhooksSection;

/**
 * FW-945: the webhook cards' endpoints: last deliveries, test message and secret rotation. FW-947: the form
 * payload follows the integrations permission. FW-953: the cards are a section of the settings tab, hidden without
 * integrations view.
 */
final class WebhookIntegrationsFunctionalTest extends FunctionalTestCase
{
    private const string URL = 'https://93.184.215.14/hook';

    private const string SECRET = 'old-secret';

    /**
     * @var list<array{method: string, url: string, options: array<string, mixed>}>
     */
    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
    }

    public function testDeliveriesAreSummarisedPerWebhook(): void
    {
        $this->persistForm(self::URL);
        /** @var WebhookAttemptRepository $attempts */
        $attempts = static::getContainer()->get(WebhookAttemptRepository::class);
        $attempts->record(new WebhookAttempt('form', 'hook', 'submission', 'submission.completed', self::URL, 204, null, 12));

        $this->client->request('GET', '/admin/api/fw/forms/form/webhook-deliveries');

        self::assertResponseIsSuccessful();
        $webhooks = $this->json()['webhooks'];
        self::assertIsArray($webhooks);
        self::assertSame(['hook'], array_keys($webhooks));
        self::assertIsArray($webhooks['hook']);
        self::assertIsArray($webhooks['hook']['last']);
        self::assertTrue($webhooks['hook']['last']['succeeded']);
        self::assertSame(204, $webhooks['hook']['last']['statusCode']);
    }

    public function testAFormWithoutDeliveriesAnswersAnEmptyObject(): void
    {
        $this->persistForm(self::URL);

        $this->client->request('GET', '/admin/api/fw/forms/form/webhook-deliveries');

        self::assertResponseIsSuccessful();
        self::assertSame('{"webhooks":{}}', $this->client->getResponse()->getContent());
    }

    public function testTheTestMessageIsASignedSamplePayload(): void
    {
        $this->persistForm(self::URL);
        $this->receiverAnswers(new MockResponse('ok', [
            'http_code' => 200,
        ]));

        $this->client->request('POST', '/admin/api/fw/forms/form/webhooks/hook/test');

        self::assertResponseIsSuccessful();
        $result = $this->json();
        self::assertTrue($result['succeeded']);
        self::assertSame(200, $result['statusCode']);

        self::assertCount(1, $this->requests);
        ['method' => $method, 'url' => $url, 'options' => $options] = $this->requests[0];
        self::assertSame('POST', $method);
        self::assertSame(self::URL, $url);
        $headers = $this->headers($options);
        self::assertSame('1', $headers['x-form-wizard-test']);
        self::assertSame('submission.created', $headers['x-form-wizard-event']);
        $body = $options['body'];
        self::assertIsString($body);
        self::assertSame(1, preg_match('/^t=(\d+),v1=[0-9a-f]{64}$/', $headers['x-form-wizard-signature'], $match));
        self::assertSame(WebhookSender::sign(self::SECRET, (int) $match[1], $body), $headers['x-form-wizard-signature']);

        /** @var array<string, mixed> $payload */
        $payload = json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('submission.created', $payload['event']);
        self::assertIsArray($payload['answers']);
        self::assertSame('name', $payload['answers'][0]['name']);

        self::assertSame([], $this->storedAttempts(), 'A test message is not a delivery.');
    }

    public function testAFailingReceiverIsReported(): void
    {
        $this->persistForm(self::URL);
        $this->receiverAnswers(new MockResponse('nope', [
            'http_code' => 500,
        ]));

        $this->client->request('POST', '/admin/api/fw/forms/form/webhooks/hook/test');

        self::assertResponseIsSuccessful();
        $result = $this->json();
        self::assertFalse($result['succeeded']);
        self::assertSame(500, $result['statusCode']);
        self::assertSame('The receiver answered 500.', $result['error']);
    }

    public function testAnAddressOnThePrivateNetworkIsNeverPosted(): void
    {
        $this->persistForm('https://127.0.0.1/hook');
        $this->receiverAnswers(new MockResponse('ok'));

        $this->client->request('POST', '/admin/api/fw/forms/form/webhooks/hook/test');

        self::assertResponseIsSuccessful();
        $result = $this->json();
        self::assertFalse($result['succeeded']);
        self::assertTrue($result['refused']);
        self::assertSame([], $this->requests);
    }

    public function testAnUnknownWebhookIsNotFound(): void
    {
        $this->persistForm(self::URL);
        $this->expectOutputRegex('/NotFoundHttpException.*\\n.*NotFoundHttpException/');

        $this->client->request('POST', '/admin/api/fw/forms/form/webhooks/other/test');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->client->request('POST', '/admin/api/fw/forms/missing/webhooks/hook/secret');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testRotatingTheSecretStoresAndReturnsANewOne(): void
    {
        $this->persistForm(self::URL);

        $this->client->request('POST', '/admin/api/fw/forms/form/webhooks/hook/secret');

        self::assertResponseIsSuccessful();
        $secret = $this->json()['secret'];
        self::assertIsString($secret);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $secret);

        $this->em->clear();
        /** @var WizardFormRepositoryInterface $forms */
        $forms = static::getContainer()->get(WizardFormRepositoryInterface::class);
        $webhooks = $forms->findByUuid('form')?->getWebhooks() ?? [];
        self::assertCount(1, $webhooks);
        self::assertSame($secret, $webhooks[0]->secret);
        self::assertSame(self::URL, $webhooks[0]->url);
        self::assertSame([WebhookEvent::Created, WebhookEvent::Completed], $webhooks[0]->events);
    }

    public function testWithoutIntegrationsViewTheFormPayloadHasNoWebhooks(): void
    {
        $this->persistForm(self::URL);
        $this->securityChecker()->deny(WebhookAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW);

        $this->client->request('GET', '/admin/api/fw/forms/form');

        self::assertResponseIsSuccessful();
        self::assertArrayNotHasKey('webhooks', $this->json());
        self::assertSame([WebhooksSection::key()], $this->json()[FormSettingsSections::HIDDEN_KEY]);
        self::assertStringNotContainsString(self::SECRET, (string) $this->client->getResponse()->getContent());
    }

    public function testWithoutIntegrationsEditThePayloadMarksOnlyTheWebhooksReadOnly(): void
    {
        $this->persistForm(self::URL);
        $this->securityChecker()->deny(WebhookAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT);

        $this->client->request('GET', '/admin/api/fw/forms/form');

        self::assertResponseIsSuccessful();
        self::assertSame([WebhooksSection::key()], $this->json()[FormSettingsSections::READ_ONLY_KEY]);
        self::assertSame([], $this->json()[FormSettingsSections::HIDDEN_KEY]);
    }

    public function testWithoutFormEditThePayloadMarksTheBuilderAndEverySectionReadOnly(): void
    {
        $this->persistForm(self::URL);
        $this->securityChecker()->deny(FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::EDIT);

        $this->client->request('GET', '/admin/api/fw/forms/form');

        self::assertResponseIsSuccessful();
        $readOnly = $this->json()[FormSettingsSections::READ_ONLY_KEY];
        self::assertIsArray($readOnly);
        self::assertContains(FormSettingsSections::STEPS, $readOnly);
        self::assertContains(WebhooksSection::key(), $readOnly);
    }

    public function testWithoutIntegrationsEditAFormSaveThatChangesWebhooksIsRefused(): void
    {
        $this->persistForm(self::URL);
        $payload = $this->formPayload();
        $this->securityChecker()->deny(WebhookAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT);

        $this->putForm([
            ...$payload,
            'webhooks' => [],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->em->clear();
        $form = $this->storedForm();
        self::assertNotNull($form);
        self::assertCount(1, $form->getWebhooks());
    }

    public function testWithoutIntegrationsEditAFormSaveWithUnchangedWebhooksSucceeds(): void
    {
        $this->persistForm(self::URL);
        $payload = $this->formPayload();
        $this->securityChecker()->deny(WebhookAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT);

        $this->putForm([
            ...$payload,
            'title' => 'Renamed',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame('Renamed', $this->json()['title']);
    }

    public function testWithoutIntegrationsViewAFormSaveWithoutWebhooksSucceeds(): void
    {
        $this->persistForm(self::URL);
        $this->securityChecker()->deny(WebhookAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW);
        $payload = $this->formPayload();

        $this->putForm([
            ...$payload,
            'title' => 'Renamed',
        ]);

        self::assertResponseIsSuccessful();
        $this->em->clear();
        $form = $this->storedForm();
        self::assertNotNull($form);
        self::assertSame(self::SECRET, $form->getWebhooks()[0]->secret);
    }

    private function receiverAnswers(MockResponse $response): void
    {
        $client = static::getContainer()->get('yiggle_form_wizard.test.webhook_http_client');
        self::assertInstanceOf(MockHttpClient::class, $client);
        $client->setResponseFactory(function (string $method, string $url, array $options) use ($response): MockResponse {
            $this->requests[] = [
                'method' => $method,
                'url' => $url,
                'options' => $options,
            ];

            return $response;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        /** @var array<string, mixed> */
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private function formPayload(): array
    {
        $this->client->request('GET', '/admin/api/fw/forms/form');
        self::assertResponseIsSuccessful();

        return $this->json();
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function putForm(array $payload): void
    {
        $this->client->request('PUT', '/admin/api/fw/forms/form', server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode($payload, \JSON_THROW_ON_ERROR));
    }

    private function storedForm(): ?WizardFormInterface
    {
        /** @var WizardFormRepositoryInterface $forms */
        $forms = static::getContainer()->get(WizardFormRepositoryInterface::class);

        return $forms->findByUuid('form');
    }

    private function securityChecker(): TestSecurityChecker
    {
        $checker = static::getContainer()->get(TestSecurityChecker::class);
        \assert($checker instanceof TestSecurityChecker);

        return $checker;
    }

    /**
     * @return list<WebhookAttempt>
     */
    private function storedAttempts(): array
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

    private function persistForm(string $url): void
    {
        $form = new WizardForm('form');
        $form->setTitle('Webhook form');
        $form->setWebhooks([new Webhook('hook', $url, [WebhookEvent::Created, WebhookEvent::Completed], self::SECRET)]);
        $step = new WizardStep('0193a1b2-0000-7000-8000-000000000001');
        $step->setTitle('Step');
        $form->addStep($step);
        $field = new WizardField('0193a1b2-0000-7000-8000-000000000002');
        $field->setName('name');
        $field->setLabel('Your name');
        $field->setType('text');
        $step->addStepField(new WizardStepField($step, $field, '0193a1b2-0000-7000-8000-000000000003'));

        $this->em->persist($field);
        $this->em->persist($form);
        $this->em->flush();
    }
}
