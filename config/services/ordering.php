<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Ordering\Application\Admin\OrderingActivityLogInterface;
use Yiggle\Hive\Ordering\Application\Admin\Shop\ShopSettingsAlertInterface;
use Yiggle\Hive\Ordering\Application\ExtraPayment\ExtraPaymentsInterface;
use Yiggle\Hive\Ordering\Application\Invoice\InvoiceLinkGeneratorInterface;
use Yiggle\Hive\Ordering\Application\Invoice\InvoiceRendererInterface;
use Yiggle\Hive\Ordering\Application\Invoice\Message\IssueMissedInvoices;
use Yiggle\Hive\Ordering\Application\Invoice\OrdersOwedAnInvoiceInterface;
use Yiggle\Hive\Ordering\Application\OfflinePayment\UnpaidOfflineOrdersInterface;
use Yiggle\Hive\Ordering\Application\Order\OrderBook;
use Yiggle\Hive\Ordering\Application\Order\OrdersOfSubmissionsInterface;
use Yiggle\Hive\Ordering\Application\OrderLine\AsOrderLineSource;
use Yiggle\Hive\Ordering\Domain\Event\CreditNoteIssuedEvent;
use Yiggle\Hive\Ordering\Domain\Event\InvoiceIssuedEvent;
use Yiggle\Hive\Ordering\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\Hive\Ordering\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Ordering\Domain\Repository\OrderStoreInterface;
use Yiggle\Hive\Ordering\Domain\Repository\RefundRepositoryInterface;
use Yiggle\Hive\Ordering\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Ordering\Infrastructure\Doctrine\ExtraPaymentQuery;
use Yiggle\Hive\Ordering\Infrastructure\Doctrine\InvoiceRepository;
use Yiggle\Hive\Ordering\Infrastructure\Doctrine\OrderRepository;
use Yiggle\Hive\Ordering\Infrastructure\Doctrine\RefundRepository;
use Yiggle\Hive\Ordering\Infrastructure\Doctrine\ShopSettingsRepository;
use Yiggle\Hive\Ordering\Infrastructure\Dompdf\PdfInvoiceRenderer;
use Yiggle\Hive\Ordering\Infrastructure\Maker\MakeOrderLineSource;
use Yiggle\Hive\Ordering\Infrastructure\Sulu\Activity\SuluOrderingActivityLog;
use Yiggle\Hive\Ordering\Infrastructure\Sulu\Search\AdminInvoiceIndexListener;
use Yiggle\Hive\Ordering\Infrastructure\Sulu\Search\AdminInvoiceReindexProvider;
use Yiggle\Hive\Ordering\Infrastructure\Symfony\InvoiceLinkGenerator;
use Yiggle\Hive\Ordering\Infrastructure\Symfony\ShopSettingsAlertMailer;
use Yiggle\Hive\Ordering\Infrastructure\Twig\HtmlInvoiceRenderer;
use Yiggle\Hive\Shared\Application\Check\SetupCheckParameters;
use Yiggle\Hive\Shared\Infrastructure\Symfony\Routing\ModuleRoutes;
use Yiggle\Hive\Submission\Application\Receipt\StoredReceiptsInterface;

/*
 * Ordering context: orders and their lines, invoices, refunds and the shop settings. Registers nothing while
 * yiggle_hive.commerce.enabled is false.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /**
     * @var array{
     *     enable_sulu: bool,
     *     commerce: array{enabled: bool, invoices: array{enabled: bool, keep_years: int}},
     * } $config
     */
    $config = $builder->getParameter('yiggle_hive.config');
    if (! $config['commerce']['enabled']) {
        return;
    }

    $invoices = $config['commerce']['invoices']['enabled'];
    $builder->setParameter('yiggle_hive.commerce.invoices.enabled', $invoices);
    $builder->setParameter('yiggle_hive.commerce.invoices.keep_years', $config['commerce']['invoices']['keep_years']);
    if ($invoices) {
        SetupCheckParameters::addQueuedMessages($builder, IssueMissedInvoices::class);
    }
    ModuleRoutes::add(
        $builder,
        website: ['@YiggleHiveBundle/src/Ordering/UserInterface/Controller/Website/'],
        admin: ['@YiggleHiveBundle/src/Ordering/UserInterface/Controller/Admin/'],
    );

    $builder->registerAttributeForAutoconfiguration(
        AsOrderLineSource::class,
        static function (ChildDefinition $definition, AsOrderLineSource $attribute): void {
            $definition->addTag(AsOrderLineSource::TAG, [
                'key' => $attribute->key,
                'kind' => $attribute->kind,
            ]);
        }
    );

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    // The maker and the Sulu admin parts have their own conditional registration.
    $services->load('Yiggle\\Hive\\Ordering\\', '../../src/Ordering/')
        ->exclude([
            __DIR__ . '/../../src/Ordering/Application/Admin/Message/',
            __DIR__ . '/../../src/Ordering/Application/Admin/MessageHandler/',
            __DIR__ . '/../../src/Ordering/Application/Invoice/Message/',
            __DIR__ . '/../../src/Ordering/Domain/',
            __DIR__ . '/../../src/Ordering/Infrastructure/Maker/',
            __DIR__ . '/../../src/Ordering/Infrastructure/Sulu/',
            __DIR__ . '/../../src/Ordering/Infrastructure/Symfony/OrderLineSourceKindsPass.php',
            __DIR__ . '/../../src/Ordering/UserInterface/Controller/Admin/',
            // Issuing is the one thing the invoice switch turns on; reading issued invoices always works.
            ...($invoices ? [] : [
                __DIR__ . '/../../src/Ordering/Application/Invoice/IssueInvoiceOnPayment.php',
                __DIR__ . '/../../src/Ordering/Application/Invoice/IssueMissedInvoicesOnBusinessDetails.php',
                __DIR__ . '/../../src/Ordering/Application/Invoice/MessageHandler/',
                __DIR__ . '/../../src/Ordering/Application/Invoice/Monitoring/',
                __DIR__ . '/../../src/Ordering/UserInterface/Command/IssueMissedInvoicesCommand.php',
            ]),
        ]);

    $services->alias(OrderRepositoryInterface::class, OrderRepository::class);
    $services->alias(OrderStoreInterface::class, OrderRepository::class);
    $services->alias(InvoiceRepositoryInterface::class, InvoiceRepository::class);
    $services->alias(RefundRepositoryInterface::class, RefundRepository::class);
    $services->alias(ExtraPaymentsInterface::class, ExtraPaymentQuery::class);
    $services->alias(InvoiceLinkGeneratorInterface::class, InvoiceLinkGenerator::class);
    $services->alias(InvoiceRendererInterface::class, PdfInvoiceRenderer::isAvailable() ? PdfInvoiceRenderer::class : HtmlInvoiceRenderer::class);
    $services->alias(OrdersOfSubmissionsInterface::class, OrderRepository::class);
    $services->alias(UnpaidOfflineOrdersInterface::class, OrderRepository::class);
    $services->alias(OrdersOwedAnInvoiceInterface::class, OrderRepository::class);
    $services->alias(StoredReceiptsInterface::class, OrderBook::class);
    $services->alias(ShopSettingsRepositoryInterface::class, ShopSettingsRepository::class);
    $services->alias(ShopSettingsAlertInterface::class, ShopSettingsAlertMailer::class);

    if ($config['enable_sulu']) {
        $services->load(
            'Yiggle\\Hive\\Ordering\\Infrastructure\\Sulu\\',
            '../../src/Ordering/Infrastructure/Sulu/'
        )->exclude([
            __DIR__ . '/../../src/Ordering/Infrastructure/Sulu/Search/',
            ...($invoices ? [] : [__DIR__ . '/../../src/Ordering/Infrastructure/Sulu/Settings/InvoiceSection.php']),
        ]);

        if ($invoices && $builder->hasExtension('sulu_search')) {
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
        }
        $services->load(
            'Yiggle\\Hive\\Ordering\\UserInterface\\Controller\\Admin\\',
            '../../src/Ordering/UserInterface/Controller/Admin/'
        );
        // Admin writes are messages on Sulu's bus, which only exists with Sulu.
        $services->load(
            'Yiggle\\Hive\\Ordering\\Application\\Admin\\MessageHandler\\',
            '../../src/Ordering/Application/Admin/MessageHandler/'
        );

        $services->alias(OrderingActivityLogInterface::class, SuluOrderingActivityLog::class);
    }

    if (class_exists(\Symfony\Bundle\MakerBundle\Maker\AbstractMaker::class)) {
        $services->set(MakeOrderLineSource::class)->tag('maker.command');
    }
};
