<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Webhook;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Domain\Contract\Factory\WizardFieldFactoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Factory\WizardStepFactoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Factory\WizardStepFieldFactoryInterface;
use Yiggle\FormWizardBundle\Domain\Model\Webhook\WebhookEvent;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAggregateInput;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Admin\WizardFormAggregateUpdater;

final class WebhookAdminSettingsTest extends TestCase
{
    private WizardFormAggregateUpdater $updater;

    protected function setUp(): void
    {
        $this->updater = new WizardFormAggregateUpdater(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(WizardStepFactoryInterface::class),
            $this->createStub(WizardFieldFactoryInterface::class),
            $this->createStub(WizardStepFieldFactoryInterface::class),
        );
    }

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

        $this->updater->apply($form, new WizardFormAggregateInput(title: 'Form'));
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
     * @param list<array<string, mixed>> $webhooks
     */
    private function save(WizardForm $form, array $webhooks): void
    {
        $this->updater->apply($form, new WizardFormAggregateInput(title: 'Form', webhooks: $webhooks));
    }
}
