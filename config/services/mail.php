<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Form\Application\Media\MediaUrlResolverInterface;
use Yiggle\Hive\Mail\Application\Port\AdminMailRecipientInterface;
use Yiggle\Hive\Mail\Application\Port\MailLogoUrlResolverInterface;
use Yiggle\Hive\Mail\Infrastructure\Check\MailerCheck;
use Yiggle\Hive\Mail\Infrastructure\Sulu\Admin\EmailFieldProvider;
use Yiggle\Hive\Mail\Infrastructure\Sulu\SuluAdminMailRecipient;
use Yiggle\Hive\Mail\Infrastructure\Sulu\SuluMailLogoUrlResolver;

/*
 * Mail context: sender, branding and the mail templates editors choose from.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /**
     * @var array{
     *     enable_sulu: bool,
     *     notifiers: array{email: array{default_from_email: string, default_from_name: string}},
     *     mail: array{brand_color: string, logo_url: ?string, footer_text: ?string, theme: array<string, mixed>, templates: array<array-key, array{label: ?string, html: string, text: ?string}>},
     * } $config
     */
    $config = $builder->getParameter('yiggle_hive.config');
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

    $services->load('Yiggle\\Hive\\Mail\\', '../../src/Mail/')
        ->exclude([
            __DIR__ . '/../../src/Mail/Infrastructure/Sulu/',
            __DIR__ . '/../../src/Mail/UserInterface/Controller/Admin/',
        ]);

    if (! $config['enable_sulu']) {
        return;
    }

    $services->load('Yiggle\\Hive\\Mail\\Infrastructure\\Sulu\\', '../../src/Mail/Infrastructure/Sulu/');
    $services->load(
        'Yiggle\\Hive\\Mail\\UserInterface\\Controller\\Admin\\',
        '../../src/Mail/UserInterface/Controller/Admin/'
    );

    // Interfaces live in the context service sets, so they are not aliased automatically.
    $services->alias(AdminMailRecipientInterface::class, SuluAdminMailRecipient::class);
    $services->alias(MailLogoUrlResolverInterface::class, SuluMailLogoUrlResolver::class);
    $services->alias(MediaUrlResolverInterface::class, SuluMailLogoUrlResolver::class);

    // Sulu reads the choices through an expression in the emails tab metadata, so the service is public.
    $services->get(EmailFieldProvider::class)->public();
};
