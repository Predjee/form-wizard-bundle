<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Yiggle\Hive\Form\Application\Media\MediaUrlResolverInterface;
use Yiggle\Hive\Notification\Application\Mail\Message\SendStatusMail;
use Yiggle\Hive\Notification\Application\Mail\Port\AdminMailRecipientInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\MailLogoUrlResolverInterface;
use Yiggle\Hive\Notification\Application\Mail\Recipient\CustomerRecipientResolver;
use Yiggle\Hive\Notification\Application\Webhook\Message\SendWebhook;
use Yiggle\Hive\Notification\Domain\Repository\WebhookAttemptRepositoryInterface;
use Yiggle\Hive\Notification\Infrastructure\Mail\Check\MailerCheck;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Admin\EmailFieldProvider;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\SuluAdminMailRecipient;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\SuluMailLogoUrlResolver;
use Yiggle\Hive\Notification\Infrastructure\Webhook\Doctrine\WebhookAttemptRepository;
use Yiggle\Hive\Shared\Application\Check\SetupCheckParameters;
use Yiggle\Hive\Shared\Application\RateLimit\RateLimitPolicy;

/*
 * Notification context: lifecycle mails with their sender, branding and templates, and outgoing webhooks.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /**
     * @var array{
     *     enable_sulu: bool,
     *     notifiers: array{email: array{default_from_email: string, default_from_name: string}},
     *     mail: array{brand_color: string, logo_url: ?string, footer_text: ?string, theme: array<string, mixed>, templates: array<array-key, array{label: ?string, html: string, text: ?string}>},
     *     spam_protection: array{interval: int, max_customer_mails: int},
     * } $config
     */
    $config = $builder->getParameter('yiggle_hive.config');
    SetupCheckParameters::addQueuedMessages($builder, SendStatusMail::class, SendWebhook::class);
    // What the sender defaults to without YIGGLE_HIVE_DEFAULT_FROM_EMAIL / _NAME; the setup check warns about the address.
    $builder->setParameter('yiggle_hive.notifiers.email.fallback_from_email', MailerCheck::PLACEHOLDER_SENDER);
    $builder->setParameter('yiggle_hive.notifiers.email.fallback_from_name', 'Yiggle Hive');
    $builder->setParameter('yiggle_hive.notifiers.email.default_from_email', $config['notifiers']['email']['default_from_email']);
    $builder->setParameter('yiggle_hive.notifiers.email.default_from_name', $config['notifiers']['email']['default_from_name']);
    $builder->setParameter('yiggle_hive.mail.brand_color', $config['mail']['brand_color']);
    $builder->setParameter('yiggle_hive.mail.logo_url', $config['mail']['logo_url']);
    $builder->setParameter('yiggle_hive.mail.footer_text', $config['mail']['footer_text']);
    $builder->setParameter('yiggle_hive.mail.theme', $config['mail']['theme']);
    $templates = [];
    foreach ($config['mail']['templates'] as $name => $template) {
        $templates[(string) $name] = [
            'label' => $template['label'] ?? (string) $name,
            'html' => $template['html'],
            'text' => $template['text'],
        ];
    }
    $builder->setParameter('yiggle_hive.mail.templates', $templates);

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load('Yiggle\\Hive\\Notification\\', '../../src/Notification/')
        ->exclude([
            __DIR__ . '/../../src/Notification/Application/Webhook/Admin/Message/',
            __DIR__ . '/../../src/Notification/Application/Webhook/Admin/MessageHandler/',
            __DIR__ . '/../../src/Notification/Domain/',
            __DIR__ . '/../../src/Notification/Infrastructure/Mail/Sulu/',
            __DIR__ . '/../../src/Notification/Infrastructure/Sulu/',
            __DIR__ . '/../../src/Notification/Infrastructure/Webhook/Sulu/',
            __DIR__ . '/../../src/Notification/UserInterface/',
        ]);

    $services->alias(WebhookAttemptRepositoryInterface::class, WebhookAttemptRepository::class);

    $services->set(CustomerRecipientResolver::LIMITER, RateLimiterFactory::class)
        ->args([
            RateLimitPolicy::of(CustomerRecipientResolver::LIMITER, $config['spam_protection']['max_customer_mails'], $config['spam_protection']['interval']),
            service(RateLimitPolicy::STORAGE),
            service('lock.factory'),
        ]);

    if (! $config['enable_sulu']) {
        return;
    }

    $services->load('Yiggle\\Hive\\Notification\\Infrastructure\\Mail\\Sulu\\', '../../src/Notification/Infrastructure/Mail/Sulu/');
    $services->load('Yiggle\\Hive\\Notification\\Infrastructure\\Sulu\\', '../../src/Notification/Infrastructure/Sulu/');
    $services->load('Yiggle\\Hive\\Notification\\Infrastructure\\Webhook\\Sulu\\', '../../src/Notification/Infrastructure/Webhook/Sulu/');
    $services->load('Yiggle\\Hive\\Notification\\UserInterface\\', '../../src/Notification/UserInterface/');
    // Admin writes are handled on sulu_message_bus, which only exists in a Sulu host.
    $services->load(
        'Yiggle\\Hive\\Notification\\Application\\Webhook\\Admin\\MessageHandler\\',
        '../../src/Notification/Application/Webhook/Admin/MessageHandler/'
    );

    // Interfaces live in the context service sets, so they are not aliased automatically.
    $services->alias(AdminMailRecipientInterface::class, SuluAdminMailRecipient::class);
    $services->alias(MailLogoUrlResolverInterface::class, SuluMailLogoUrlResolver::class);
    $services->alias(MediaUrlResolverInterface::class, SuluMailLogoUrlResolver::class);

    // Sulu reads the choices through an expression in the emails tab metadata, so the service is public.
    $services->get(EmailFieldProvider::class)->public();
};
