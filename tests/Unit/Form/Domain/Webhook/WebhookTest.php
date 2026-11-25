<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Domain\Webhook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\Webhook;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookEvent;

final class WebhookTest extends TestCase
{
    public function testRoundTripsThroughArrayAndDropsUnknownEvents(): void
    {
        $webhook = Webhook::fromArray([
            'id' => 'hook-1',
            'url' => 'https://hooks.example.com',
            'events' => ['submission.completed', 'submission.deleted', 42],
            'secret' => 'secret',
        ]);

        self::assertNotNull($webhook);
        self::assertSame([WebhookEvent::Completed], $webhook->events);
        self::assertSame([
            'id' => 'hook-1',
            'url' => 'https://hooks.example.com',
            'events' => ['submission.completed'],
            'secret' => 'secret',
        ], $webhook->toArray());
        self::assertEquals($webhook, Webhook::fromArray($webhook->toArray()));
    }

    #[DataProvider('invalidData')]
    public function testRejectsIncompleteData(mixed $data): void
    {
        self::assertNull(Webhook::fromArray($data));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidData(): iterable
    {
        yield 'not an array' => ['https://hooks.example.com'];
        yield 'missing id' => [[
            'url' => 'https://hooks.example.com',
            'secret' => 's',
        ]];
        yield 'missing url' => [[
            'id' => 'hook-1',
            'secret' => 's',
        ]];
        yield 'missing secret' => [[
            'id' => 'hook-1',
            'url' => 'https://hooks.example.com',
        ]];
        yield 'non-string secret' => [[
            'id' => 'hook-1',
            'url' => 'https://hooks.example.com',
            'secret' => 1,
        ]];
    }

    public function testListensOnlyToChosenEvents(): void
    {
        $webhook = new Webhook('hook-1', 'https://hooks.example.com', [WebhookEvent::Created], 'secret');

        self::assertTrue($webhook->listensTo(WebhookEvent::Created));
        self::assertFalse($webhook->listensTo(WebhookEvent::Completed));
    }
}
