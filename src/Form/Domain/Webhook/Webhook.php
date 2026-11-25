<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Webhook;

/**
 * An outgoing webhook of one form: where to post, on which events, and the secret its signature uses.
 *
 * @api
 */
final readonly class Webhook
{
    /**
     * @param list<WebhookEvent> $events
     */
    public function __construct(
        public string $id,
        public string $url,
        public array $events,
        public string $secret,
    ) {
    }

    public function listensTo(WebhookEvent $event): bool
    {
        return \in_array($event, $this->events, true);
    }

    public static function fromArray(mixed $data): ?self
    {
        if (! \is_array($data) || ! \is_string($data['id'] ?? null) || ! \is_string($data['url'] ?? null) || ! \is_string($data['secret'] ?? null)) {
            return null;
        }

        $events = [];
        foreach (\is_array($data['events'] ?? null) ? $data['events'] : [] as $event) {
            $known = \is_string($event) ? WebhookEvent::tryFrom($event) : null;
            if ($known !== null) {
                $events[] = $known;
            }
        }

        return new self($data['id'], $data['url'], $events, $data['secret']);
    }

    /**
     * @return array{id: string, url: string, events: list<string>, secret: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url,
            'events' => array_map(static fn (WebhookEvent $event): string => $event->value, $this->events),
            'secret' => $this->secret,
        ];
    }
}
