<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Webhook\Domain\Repository\WebhookAttemptRepositoryInterface;
use Yiggle\FormWizardBundle\Webhook\Infrastructure\Doctrine\WebhookAttemptRepository;

/*
 * Webhook context: delivering submissions to external endpoints.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /** @var array{enable_sulu: bool} $config */
    $config = $builder->getParameter('yiggle_form_wizard.config');

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load('Yiggle\\FormWizardBundle\\Webhook\\', '../../src/Webhook/')
        ->exclude([
            __DIR__ . '/../../src/Webhook/Application/Admin/Message/',
            __DIR__ . '/../../src/Webhook/Application/Admin/MessageHandler/',
            __DIR__ . '/../../src/Webhook/Infrastructure/Sulu/',
            __DIR__ . '/../../src/Webhook/UserInterface/Controller/Admin/',
        ]);

    $services->alias(WebhookAttemptRepositoryInterface::class, WebhookAttemptRepository::class);

    if ($config['enable_sulu']) {
        $services->load(
            'Yiggle\\FormWizardBundle\\Webhook\\UserInterface\\Controller\\Admin\\',
            '../../src/Webhook/UserInterface/Controller/Admin/'
        );
        $services->load('Yiggle\\FormWizardBundle\\Webhook\\Infrastructure\\Sulu\\', '../../src/Webhook/Infrastructure/Sulu/');
        // Admin writes are handled on sulu_message_bus, which only exists in a Sulu host.
        $services->load(
            'Yiggle\\FormWizardBundle\\Webhook\\Application\\Admin\\MessageHandler\\',
            '../../src/Webhook/Application/Admin/MessageHandler/'
        );
    }
};
