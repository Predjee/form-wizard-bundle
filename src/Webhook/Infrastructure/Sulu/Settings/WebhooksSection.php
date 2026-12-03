<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Infrastructure\Sulu\Settings;

use Symfony\Component\Uid\Uuid;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SecuredFormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\Webhook;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookEvent;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookUrlPolicy;
use Yiggle\FormWizardBundle\Webhook\Application\Admin\WebhookAdminKeys;
use Yiggle\FormWizardBundle\Webhook\Domain\Repository\WebhookAttemptRepositoryInterface;

/**
 * The addresses a form calls when a submission is created or completed: the last section of the settings tab.
 *
 * @internal
 */
final readonly class WebhooksSection implements SecuredFormSettingsSectionInterface, FormSettingsSummaryInterface
{
    public function __construct(
        private WebhookAttemptRepositoryInterface $attempts,
    ) {
    }

    // The secrets are in these values: without integrations view they never reach the browser.
    #[\Override]
    public function securityContext(): string
    {
        return WebhookAdminKeys::SECURITY_CONTEXT;
    }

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
            ->help('yiggle_form_wizard.webhook.settings.info')
            ->collapsed();
        // One card per webhook as a sentence, with its last delivery, a test message and the secret (FW-945).
        $section->field('webhooks', 'fw_webhooks');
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
    public function summary(WizardFormInterface $form): SettingsSummary
    {
        $webhookIds = array_map(static fn (Webhook $webhook): string => $webhook->id, $form->getWebhooks());

        return new SettingsSummary('yiggle_form_wizard.webhook.settings.summary', [
            'count' => \count($webhookIds),
            'last' => $this->lastDelivery($form, $webhookIds),
        ]);
    }

    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $rows = new SettingsPayload($payload)->rows('webhooks');
        if ($rows !== null) {
            $form->setWebhooks($this->webhooks($rows, $form->getWebhooks()));
        }
    }

    /**
     * Attempts of removed webhooks are kept for a while; they say nothing about the current connections.
     *
     * @param list<string> $webhookIds
     */
    private function lastDelivery(WizardFormInterface $form, array $webhookIds): string
    {
        if ($webhookIds === []) {
            return 'none';
        }

        foreach ($this->attempts->latestForForm($form->getUuid()) as $attempt) {
            if (\in_array($attempt->getWebhookId(), $webhookIds, true)) {
                return $attempt->isSuccessful() ? 'succeeded' : 'failed';
            }
        }

        return 'none';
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
