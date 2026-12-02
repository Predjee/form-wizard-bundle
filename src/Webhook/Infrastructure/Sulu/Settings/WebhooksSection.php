<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsMapperSection;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsBlockType;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookEvent;

/**
 * The addresses a form calls when a submission is created or completed.
 *
 * @internal
 */
final readonly class WebhooksSection extends FormSettingsMapperSection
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
}
