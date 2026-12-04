<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Processing\Application\Admin\ProcessingActivityLogInterface;
use Yiggle\FormWizardBundle\Processing\Application\Query\ProcessingQueryInterface;
use Yiggle\FormWizardBundle\Processing\Application\Queue\MessageQueueInterface;
use Yiggle\FormWizardBundle\Processing\Application\Queue\WorkerHeartbeatInterface;
use Yiggle\FormWizardBundle\Processing\Infrastructure\Doctrine\DoctrineProcessingQuery;
use Yiggle\FormWizardBundle\Processing\Infrastructure\Messenger\MessageQueueInspector;
use Yiggle\FormWizardBundle\Processing\Infrastructure\Messenger\WorkerHeartbeat;
use Yiggle\FormWizardBundle\Processing\Infrastructure\Sulu\Activity\SuluProcessingActivityLog;

/*
 * Processing context: background queue monitoring and the processing dashboard.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /** @var array{enable_sulu: bool, processing: array{queue_transport: string, failure_transport: string}} $config */
    $config = $builder->getParameter('yiggle_form_wizard.config');
    $builder->setParameter('yiggle_form_wizard.processing.queue_transport', $config['processing']['queue_transport']);
    $builder->setParameter('yiggle_form_wizard.processing.failure_transport', $config['processing']['failure_transport']);

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load('Yiggle\\FormWizardBundle\\Processing\\', '../../src/Processing/')
        ->exclude([
            __DIR__ . '/../../src/Processing/Infrastructure/Sulu/',
            __DIR__ . '/../../src/Processing/UserInterface/Controller/Admin/',
        ]);

    $services->alias(MessageQueueInterface::class, MessageQueueInspector::class);
    $services->alias(WorkerHeartbeatInterface::class, WorkerHeartbeat::class);
    $services->alias(ProcessingQueryInterface::class, DoctrineProcessingQuery::class);

    if ($config['enable_sulu']) {
        $services->load(
            'Yiggle\\FormWizardBundle\\Processing\\UserInterface\\Controller\\Admin\\',
            '../../src/Processing/UserInterface/Controller/Admin/'
        );
        $services->load('Yiggle\\FormWizardBundle\\Processing\\Infrastructure\\Sulu\\', '../../src/Processing/Infrastructure/Sulu/');
        $services->alias(ProcessingActivityLogInterface::class, SuluProcessingActivityLog::class);
    }
};
