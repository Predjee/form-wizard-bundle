<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Notification\Application\Webhook\EventListener;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Webhook\Webhook;
use Yiggle\Hive\Form\Domain\Webhook\WebhookEvent;
use Yiggle\Hive\Notification\Application\Webhook\EventListener\WebhookTrigger;
use Yiggle\Hive\Notification\Application\Webhook\Message\SendWebhook;
use Yiggle\Hive\Submission\Domain\Event\WizardSubmissionCompletedEvent;
use Yiggle\Hive\Submission\Domain\Event\WizardSubmissionCreatedEvent;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;

final class WebhookTriggerTest extends TestCase
{
    /**
     * @var list<object>
     */
    private array $dispatched = [];

    private WebhookTrigger $trigger;

    private WizardForm $form;

    private WizardSubmission $submission;

    protected function setUp(): void
    {
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            $this->dispatched[] = $message;

            return new Envelope($message);
        });
        $this->trigger = new WebhookTrigger($bus);

        $this->form = new WizardForm('form');
        $this->form->setWebhooks([
            new Webhook('on-created', 'https://a.example.com', [WebhookEvent::Created], 'a'),
            new Webhook('on-both', 'https://b.example.com', [WebhookEvent::Created, WebhookEvent::Completed], 'b'),
            new Webhook('on-completed', 'https://c.example.com', [WebhookEvent::Completed], 'c'),
        ]);
        $this->submission = new WizardSubmission('submission');
    }

    public function testCreatedQueuesOneMessagePerListeningWebhook(): void
    {
        $this->trigger->onCreated(new WizardSubmissionCreatedEvent($this->form, $this->submission, []));

        self::assertEquals([
            new SendWebhook('submission', 'on-created', 'submission.created'),
            new SendWebhook('submission', 'on-both', 'submission.created'),
        ], $this->dispatched);
    }

    public function testCompletedQueuesOneMessagePerListeningWebhook(): void
    {
        $this->trigger->onCompleted(new WizardSubmissionCompletedEvent($this->form, $this->submission));

        self::assertEquals([
            new SendWebhook('submission', 'on-both', 'submission.completed'),
            new SendWebhook('submission', 'on-completed', 'submission.completed'),
        ], $this->dispatched);
    }

    public function testFormWithoutWebhooksQueuesNothing(): void
    {
        $this->trigger->onCompleted(new WizardSubmissionCompletedEvent(new WizardForm('other'), $this->submission));

        self::assertSame([], $this->dispatched);
    }
}
