<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Infrastructure\Sulu\Settings;

use Symfony\Component\Uid\Uuid;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsBlockType;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\Webhook;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookEvent;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookUrlPolicy;

/**
 * The addresses a form calls when a submission is created or completed.
 *
 * @internal
 */
final readonly class WebhooksSection implements FormSettingsSectionInterface
{
    #[\Override]
    public static function key(): string
    {
        return 'webhook.webhooks';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['webhooks'];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::SETTINGS;
    }

    #[\Override]
    public function position(): int
    {
        return 600;
    }

    #[\Override]
    public function isAvailable(): bool
    {
        return true;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('yiggle_form_wizard.webhook.settings.title')
            ->help('yiggle_form_wizard.webhook.settings.info');
        $section->blocks('webhooks', 'yiggle_form_wizard.webhook.settings.title')
            ->blockType('webhook', 'yiggle_form_wizard.webhook.settings.webhook', static function (SettingsBlockType $webhook): void {
                $webhook->url('url', 'yiggle_form_wizard.webhook.settings.url')->required()
                    ->paramList('schemes', [
                        'https://' => null,
                    ])
                    ->paramList('defaults', [
                        'scheme' => 'https://',
                    ]);
                $webhook->select('events', 'yiggle_form_wizard.webhook.settings.events')->required()->colspan(6)
                    ->choices([
                        WebhookEvent::Created->value => 'yiggle_form_wizard.webhook.settings.event_created',
                        WebhookEvent::Completed->value => 'yiggle_form_wizard.webhook.settings.event_completed',
                    ]);
                $webhook->text('secret', 'yiggle_form_wizard.webhook.settings.secret')->colspan(6)->readOnly()
                    ->help('yiggle_form_wizard.webhook.settings.secret_info');
                $webhook->field('id', 'text_line')->hidden();
            });
    }

    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        return [
            'webhooks' => array_map(static fn (Webhook $webhook): array => [
                'type' => 'webhook',
                ...$webhook->toArray(),
            ], $form->getWebhooks()),
        ];
    }

    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $rows = (new SettingsPayload($payload))->rows('webhooks');
        if ($rows !== null) {
            $form->setWebhooks($this->webhooks($rows, $form->getWebhooks()));
        }
    }

    /**
     * Secrets are generated here and never taken from the request, so an editor cannot choose a weak one.
     *
     * @param list<array<string, mixed>> $rows
     * @param list<Webhook> $existing
     * @return list<Webhook>
     */
    private function webhooks(array $rows, array $existing): array
    {
        $secrets = [];
        foreach ($existing as $webhook) {
            $secrets[$webhook->id] = $webhook->secret;
        }

        $webhooks = [];
        foreach ($rows as $row) {
            $url = \is_string($row['url'] ?? null) ? trim($row['url']) : '';
            if ($url === '') {
                continue;
            }
            if (! WebhookUrlPolicy::isAllowed($url)) {
                throw new InvalidWizardDefinition(\sprintf('"%s" cannot be used for a webhook: use an https address on the internet.', $url));
            }

            $events = [];
            foreach (\is_array($row['events'] ?? null) ? $row['events'] : [] as $event) {
                $known = \is_string($event) ? WebhookEvent::tryFrom($event) : null;
                if ($known !== null) {
                    $events[] = $known;
                }
            }
            if ($events === []) {
                throw new InvalidWizardDefinition(\sprintf('Choose when the webhook "%s" is called.', $url));
            }

            $id = \is_string($row['id'] ?? null) && isset($secrets[$row['id']]) ? $row['id'] : Uuid::v7()->toRfc4122();
            $webhooks[] = new Webhook($id, $url, array_values(array_unique($events, \SORT_REGULAR)), $secrets[$id] ?? bin2hex(random_bytes(32)));
        }

        return $webhooks;
    }
}
