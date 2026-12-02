<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Webhook\Infrastructure\Sulu\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookEvent;
use Yiggle\FormWizardBundle\Tests\Support\Form\SummarySentences;
use Yiggle\FormWizardBundle\Tests\Support\Webhook\InMemoryWebhookAttempts;
use Yiggle\FormWizardBundle\Webhook\Domain\Model\WebhookAttempt;
use Yiggle\FormWizardBundle\Webhook\Infrastructure\Sulu\Settings\WebhooksSection;

final class WebhooksSectionTest extends TestCase
{
    public function testNewWebhookGetsGeneratedSecretThatSurvivesLaterSaves(): void
    {
        $form = new WizardForm('form');
        $this->save($form, [[
            'url' => ' https://hooks.example.com/form ',
            'events' => ['submission.completed', 'submission.completed', 'nope'],
            'secret' => 'chosen-by-editor',
        ]]);

        [$webhook] = $form->getWebhooks();
        self::assertSame('https://hooks.example.com/form', $webhook->url);
        self::assertSame([WebhookEvent::Completed], $webhook->events);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $webhook->secret);

        $this->save($form, [[
            'id' => $webhook->id,
            'url' => 'https://hooks.example.com/other',
            'events' => ['submission.created'],
            'secret' => 'chosen-by-editor',
        ]]);

        [$saved] = $form->getWebhooks();
        self::assertSame($webhook->id, $saved->id);
        self::assertSame($webhook->secret, $saved->secret);
        self::assertSame('https://hooks.example.com/other', $saved->url);
    }

    public function testReadShowsEachWebhookAsABlock(): void
    {
        $form = new WizardForm('form');
        $this->save($form, [[
            'url' => 'https://hooks.example.com',
            'events' => ['submission.created'],
        ]]);

        $webhooks = new WebhooksSection(new InMemoryWebhookAttempts())->read($form)['webhooks'];

        self::assertIsArray($webhooks);
        self::assertSame([
            'type' => 'webhook',
            ...$form->getWebhooks()[0]->toArray(),
        ], $webhooks[0]);
    }

    public function testUnknownIdGetsNewIdAndSecret(): void
    {
        $form = new WizardForm('form');
        $this->save($form, [[
            'id' => 'made-up',
            'url' => 'https://hooks.example.com',
            'events' => ['submission.created'],
        ]]);

        [$webhook] = $form->getWebhooks();
        self::assertNotSame('made-up', $webhook->id);
    }

    public function testEmptyUrlsAreSkippedAndNullKeepsWebhooks(): void
    {
        $form = new WizardForm('form');
        $this->save($form, [
            [
                'url' => '  ',
                'events' => ['submission.created'],
            ],
            [
                'url' => 'https://hooks.example.com',
                'events' => ['submission.created'],
            ],
        ]);
        self::assertCount(1, $form->getWebhooks());

        new WebhooksSection(new InMemoryWebhookAttempts())->write($form, []);
        self::assertCount(1, $form->getWebhooks());

        $this->save($form, []);
        self::assertSame([], $form->getWebhooks());
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('invalidWebhooks')]
    public function testRejectsInvalidWebhook(array $input, string $message): void
    {
        $this->expectException(InvalidWizardDefinition::class);
        $this->expectExceptionMessage($message);

        $this->save(new WizardForm('form'), [$input]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidWebhooks(): iterable
    {
        yield 'plain http' => [[
            'url' => 'http://hooks.example.com',
            'events' => ['submission.created'],
        ], 'http://hooks.example.com'];
        yield 'private address' => [[
            'url' => 'https://10.0.0.5',
            'events' => ['submission.created'],
        ], 'https://10.0.0.5'];
        yield 'no events' => [[
            'url' => 'https://hooks.example.com',
            'events' => [],
        ], 'Choose when'];
        yield 'only unknown events' => [[
            'url' => 'https://hooks.example.com',
            'events' => ['nope'],
        ], 'Choose when'];
    }

    /**
     * @return iterable<string, array{int, list<array{int, ?int}>, string, string}>
     */
    public static function connectionStates(): iterable
    {
        yield 'none' => [0, [], 'No connections', 'Geen koppelingen'];
        yield 'never delivered' => [1, [], '1 connection active', '1 koppeling actief'];
        yield 'last failed' => [2, [[0, 200], [1, 500]], '2 connections active · last delivery failed', '2 koppelingen actief · laatste levering mislukt'];
        yield 'last succeeded' => [2, [[1, null], [0, 204]], '2 connections active · last delivery succeeded', '2 koppelingen actief · laatste levering gelukt'];
        yield 'removed connection ignored' => [1, [[0, 200], [-1, 500]], '1 connection active · last delivery succeeded', '1 koppeling actief · laatste levering gelukt'];
    }

    /**
     * @param list<array{int, ?int}> $attempts webhook index (-1 for a removed one) and status code, oldest first
     */
    #[DataProvider('connectionStates')]
    public function testSummary(int $count, array $attempts, string $en, string $nl): void
    {
        $form = new WizardForm('form');
        $this->save($form, array_map(static fn (int $index): array => [
            'url' => 'https://hooks.example.com/' . $index,
            'events' => ['submission.created'],
        ], $count === 0 ? [] : range(0, $count - 1)));
        $webhooks = $form->getWebhooks();

        $repository = new InMemoryWebhookAttempts();
        foreach ($attempts as [$index, $status]) {
            $repository->record(new WebhookAttempt($form->getUuid(), $webhooks[$index]->id ?? 'removed', 'submission', 'submission.created', 'https://hooks.example.com', $status, $status === null ? 'timeout' : null, 10));
        }
        $repository->record(new WebhookAttempt('other-form', $webhooks[0]->id ?? 'removed', 'submission', 'submission.created', 'https://hooks.example.com', 500, null, 10));

        $summary = new WebhooksSection($repository)->summary($form);

        self::assertSame($en, SummarySentences::render($summary, 'en'));
        self::assertSame($nl, SummarySentences::render($summary, 'nl'));
    }

    /**
     * @param list<array<string, mixed>> $webhooks
     */
    private function save(WizardForm $form, array $webhooks): void
    {
        new WebhooksSection(new InMemoryWebhookAttempts())->write($form, [
            'webhooks' => $webhooks,
        ]);
    }
}
