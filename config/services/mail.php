<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Form\Application\Media\MediaUrlResolverInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\AdminMailRecipientInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\MailLogoUrlResolverInterface;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\SuluAdminMailRecipient;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\SuluMailLogoUrlResolver;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Symfony\SubmissionMailer;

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
    $config = $builder->getParameter('yiggle_form_wizard.config');
    $builder->setParameter('yiggle_form_wizard.notifiers.email.default_from_email', $config['notifiers']['email']['default_from_email']);
    $builder->setParameter('yiggle_form_wizard.notifiers.email.default_from_name', $config['notifiers']['email']['default_from_name']);
    $builder->setParameter('yiggle_form_wizard.mail.brand_color', $config['mail']['brand_color']);
    $builder->setParameter('yiggle_form_wizard.mail.logo_url', $config['mail']['logo_url']);
    $builder->setParameter('yiggle_form_wizard.mail.footer_text', $config['mail']['footer_text']);
    $builder->setParameter('yiggle_form_wizard.mail.theme', $config['mail']['theme']);
    $templates = [];
    foreach ($config['mail']['templates'] as $name => $template) {
        $templates[(string) $name] = [
            'label' => $template['label'] ?? (string) $name,
            'html' => $template['html'],
            'text' => $template['text'],
        ];
    }
    $builder->setParameter('yiggle_form_wizard.mail.templates', $templates);

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load('Yiggle\\FormWizardBundle\\Mail\\', '../../src/Mail/')
        ->exclude([
            __DIR__ . '/../../src/Mail/Infrastructure/Sulu/',
            __DIR__ . '/../../src/Mail/UserInterface/Controller/Admin/',
        ]);

    $services->get(SubmissionMailer::class)
        ->arg('$defaultFromEmail', param('yiggle_form_wizard.notifiers.email.default_from_email'))
        ->arg('$defaultFromName', param('yiggle_form_wizard.notifiers.email.default_from_name'));

    if (! $config['enable_sulu']) {
        return;
    }

    $services->load('Yiggle\\FormWizardBundle\\Mail\\Infrastructure\\Sulu\\', '../../src/Mail/Infrastructure/Sulu/');
    $services->load(
        'Yiggle\\FormWizardBundle\\Mail\\UserInterface\\Controller\\Admin\\',
        '../../src/Mail/UserInterface/Controller/Admin/'
    );

    // Interfaces live in the context service sets, so they are not aliased automatically.
    $services->alias(AdminMailRecipientInterface::class, SuluAdminMailRecipient::class);
    $services->alias(MailLogoUrlResolverInterface::class, SuluMailLogoUrlResolver::class);
    $services->alias(MediaUrlResolverInterface::class, SuluMailLogoUrlResolver::class);
};
