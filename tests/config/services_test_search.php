<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\CreditNoteIssuedEvent;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\InvoiceIssuedEvent;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Search\AdminInvoiceIndexListener;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Search\AdminInvoiceReindexProvider;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Activity\WizardFormCreatedActivityEvent;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Activity\WizardFormModifiedActivityEvent;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Activity\WizardFormRemovedActivityEvent;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Activity\WizardFormRestoredActivityEvent;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Search\AdminFormIndexListener;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Search\AdminFormReindexProvider;
use Yiggle\FormWizardBundle\Tests\Support\Shared\FlushDispatchingDomainEventCollector;

/*
 * The search wiring a Sulu host gets from config/services/form.php and commerce.php; the test kernel runs without enable_sulu.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
        ->autowire();

    $services->set(FlushDispatchingDomainEventCollector::class)
        ->tag('doctrine.event_listener', [
            'event' => 'postFlush',
        ]);
    $services->alias(DomainEventCollectorInterface::class, FlushDispatchingDomainEventCollector::class);

    $services->set(AdminFormReindexProvider::class)
        ->arg('$formClass', param('yiggle_form_wizard.model.form.class'))
        ->tag('cmsig_seal.reindex_provider');

    $listener = $services->set(AdminFormIndexListener::class)
        ->arg('$messageBus', service('sulu_message_bus'));
    foreach ([
        WizardFormCreatedActivityEvent::class,
        WizardFormModifiedActivityEvent::class,
        WizardFormRemovedActivityEvent::class,
        WizardFormRestoredActivityEvent::class,
    ] as $event) {
        $listener->tag('kernel.event_listener', [
            'event' => $event,
        ]);
    }

    $services->set(AdminInvoiceReindexProvider::class)
        ->tag('cmsig_seal.reindex_provider');

    $services->set(AdminInvoiceIndexListener::class)
        ->arg('$messageBus', service('sulu_message_bus'))
        ->tag('kernel.event_listener', [
            'event' => InvoiceIssuedEvent::class,
            'method' => 'onIssued',
        ])
        ->tag('kernel.event_listener', [
            'event' => CreditNoteIssuedEvent::class,
            'method' => 'onIssued',
        ])
        ->tag('doctrine.event_listener', [
            'event' => 'preRemove',
        ])
        ->tag('doctrine.event_listener', [
            'event' => 'postFlush',
        ]);
};
