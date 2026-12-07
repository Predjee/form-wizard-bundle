<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Mollie\Api\MollieApiClient;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceActivityLogInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Inbox\RefundedSubmissionsInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop\ShopSettingsAlertInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountHolderInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Export\LatestPaymentStatusesInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Invoice\InvoiceLinkGeneratorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Invoice\InvoiceRendererInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Order\OrderBook;
use Yiggle\FormWizardBundle\Commerce\Application\Order\OrdersOfSubmissionsInterface;
use Yiggle\FormWizardBundle\Commerce\Application\OrderLine\AsOrderLineSource;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\AsPaymentProvider;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\FormPaymentProfile;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentCompletionGate;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistry;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentRetryUrlGeneratorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\WizardPaymentInitiator;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\WizardPaymentInitiatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Pricing\PriceCalculator;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\SellerTaxProfileInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\SellerTaxRatePercentages;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\StoredSellerTaxProfile;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\TaxRateResolver;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\TaxRateResolverInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\VatNumberRegistryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\CreditNoteIssuedEvent;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\InvoiceIssuedEvent;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeSeriesRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\RefundRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\TaxRateEntryRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\DiscountCodeRepository;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\DiscountCodeSeriesRepository;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\FormPaymentSettingsRepository;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\InvoiceRepository;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\OrderRepository;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\RefundRepository;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\ShopSettingsRepository;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\SubmissionPaymentRepository;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\TaxRateEntryRepository;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Dompdf\PdfInvoiceRenderer;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Fake\FakePaymentController;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Maker\MakeWizardOrderLineSource;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Maker\MakeWizardPaymentProvider;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Mollie\MollieClientFactory;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Mollie\MollieProvider;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Activity\SuluCommerceActivityLog;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\PaymentProviderValuesProvider;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Search\AdminInvoiceIndexListener;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Search\AdminInvoiceReindexProvider;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\SellerCountryValuesProvider;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Symfony\InvoiceLinkGenerator;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Symfony\PaymentRetryUrlGenerator;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Symfony\ShopSettingsAlertMailer;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Twig\HtmlInvoiceRenderer;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Vies\ViesVatNumberRegistry;
use Yiggle\FormWizardBundle\Commerce\UserInterface\Controller\Admin\DiscountFormAccess;
use Yiggle\FormWizardBundle\Commerce\UserInterface\Discount\SessionDiscountHolder;
use Yiggle\FormWizardBundle\Form\Application\Commerce\FormPaymentProfileInterface;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Pricing\TaxRatePercentagesInterface;
use Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\FormWizardBundle\Submission\Application\Receipt\StoredReceiptsInterface;

/*
 * Commerce module: prices, receipts, discounts and payments. Registers nothing while
 * yiggle_form_wizard.commerce.enabled is false, so the core never has to know the module exists.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /**
     * @var array{
     *     enable_sulu: bool,
     *     commerce: array{
     *         enabled: bool,
     *         payment: array{mollie: array{enabled: ?bool, api_key: ?string, webhook_url_base: ?string}, fake: array{enabled: ?bool}},
     *         discount_codes: array{max_codes_per_run: int},
     *         invoices: array{keep_years: int},
     *     },
     * } $config
     */
    $config = $builder->getParameter('yiggle_form_wizard.config');
    $commerce = $config['commerce'];
    $builder->setParameter('yiggle_form_wizard.commerce.enabled', $commerce['enabled']);
    $builder->setParameter('yiggle_form_wizard.commerce.discount_codes.max_codes_per_run', $commerce['discount_codes']['max_codes_per_run']);
    $builder->setParameter('yiggle_form_wizard.commerce.invoices.keep_years', $commerce['invoices']['keep_years']);
    $payment = $commerce['payment'];
    $fakeEnabled = $commerce['enabled'] && ($payment['fake']['enabled'] ?? (bool) $builder->getParameter('kernel.debug'));

    // Controller directories per route set of FormWizardRouteLoader.
    $builder->setParameter('yiggle_form_wizard.routing.module_directories', $commerce['enabled'] ? [
        'website' => [
            '@YiggleFormWizardBundle/src/Commerce/UserInterface/Controller/Website/',
            ...($fakeEnabled ? ['@YiggleFormWizardBundle/src/Commerce/Infrastructure/Fake/'] : []),
        ],
        'admin' => ['@YiggleFormWizardBundle/src/Commerce/UserInterface/Controller/Admin/'],
    ] : []);

    if (! $commerce['enabled']) {
        return;
    }

    // Null decides at runtime: the API key is usually an env placeholder, which is never empty at compile time.
    $builder->setParameter('yiggle_form_wizard.payment.mollie.enabled', $payment['mollie']['enabled']);
    $builder->setParameter('yiggle_form_wizard.payment.mollie.api_key', $payment['mollie']['api_key']);
    $builder->setParameter('yiggle_form_wizard.payment.mollie.webhook_url_base', $payment['mollie']['webhook_url_base']);

    // The 0.5 name is a class_alias kept until 2.0; Symfony matches attributes by the name written in the class.
    foreach ([AsPaymentProvider::class, 'Yiggle\\FormWizardBundle\\Commerce\\Infrastructure\\Symfony\\AsPaymentProvider'] as $attributeName) {
        $builder->registerAttributeForAutoconfiguration(
            $attributeName,
            static function (ChildDefinition $definition, AsPaymentProvider $attribute): void {
                $definition->addTag(AsPaymentProvider::TAG, [
                    'alias' => $attribute->alias,
                ]);
            }
        );
    }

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

    // Providers (Fake, Mollie), the maker and the Sulu admin parts have their own conditional registration.
    $services->load('Yiggle\\FormWizardBundle\\Commerce\\', '../../src/Commerce/')
        ->exclude([
            __DIR__ . '/../../src/Commerce/Application/Admin/Message/',
            __DIR__ . '/../../src/Commerce/Application/Admin/MessageHandler/',
            __DIR__ . '/../../src/Commerce/Domain/',
            __DIR__ . '/../../src/Commerce/Infrastructure/Fake/',
            __DIR__ . '/../../src/Commerce/Infrastructure/Mollie/',
            __DIR__ . '/../../src/Commerce/Infrastructure/Maker/',
            __DIR__ . '/../../src/Commerce/Infrastructure/Sulu/',
            __DIR__ . '/../../src/Commerce/Infrastructure/Symfony/AsPaymentProvider.php',
            __DIR__ . '/../../src/Commerce/Infrastructure/Symfony/OrderLineSourceKindsPass.php',
            __DIR__ . '/../../src/Commerce/UserInterface/Controller/Admin/',
        ]);

    $services->set(PaymentProviderRegistry::class)->public();

    $services->alias(PaymentProviderRegistryInterface::class, PaymentProviderRegistry::class);
    $services->alias(FormPaymentProfileInterface::class, FormPaymentProfile::class);
    $services->alias(PriceCalculatorInterface::class, PriceCalculator::class);
    $services->alias(WizardPaymentInitiatorInterface::class, WizardPaymentInitiator::class);
    $services->alias(PaymentRetryUrlGeneratorInterface::class, PaymentRetryUrlGenerator::class);
    $services->alias(DiscountCodeRepositoryInterface::class, DiscountCodeRepository::class);
    $services->alias(DiscountCodeSeriesRepositoryInterface::class, DiscountCodeSeriesRepository::class);
    $services->alias(DiscountHolderInterface::class, SessionDiscountHolder::class);
    $services->alias(FormPaymentSettingsRepositoryInterface::class, FormPaymentSettingsRepository::class);
    $services->alias(SubmissionPaymentRepositoryInterface::class, SubmissionPaymentRepository::class);
    $services->alias(LatestPaymentStatusesInterface::class, SubmissionPaymentRepository::class);
    $services->alias(RefundedSubmissionsInterface::class, SubmissionPaymentRepository::class);
    $services->alias(CompletionGateInterface::class, PaymentCompletionGate::class);
    $services->alias(OrderRepositoryInterface::class, OrderRepository::class);
    $services->alias(InvoiceRepositoryInterface::class, InvoiceRepository::class);
    $services->alias(RefundRepositoryInterface::class, RefundRepository::class);
    $services->alias(InvoiceLinkGeneratorInterface::class, InvoiceLinkGenerator::class);
    // PDF when the host installed dompdf (suggested), otherwise the HTML page.
    $services->alias(InvoiceRendererInterface::class, PdfInvoiceRenderer::isAvailable() ? PdfInvoiceRenderer::class : HtmlInvoiceRenderer::class);
    $services->alias(OrdersOfSubmissionsInterface::class, OrderRepository::class);
    $services->alias(StoredReceiptsInterface::class, OrderBook::class);
    $services->alias(TaxRateEntryRepositoryInterface::class, TaxRateEntryRepository::class);
    $services->alias(TaxRateResolverInterface::class, TaxRateResolver::class);
    $services->alias(ShopSettingsRepositoryInterface::class, ShopSettingsRepository::class);
    $services->alias(SellerTaxProfileInterface::class, StoredSellerTaxProfile::class);
    $services->alias(ShopSettingsAlertInterface::class, ShopSettingsAlertMailer::class);
    $services->alias(TaxRatePercentagesInterface::class, SellerTaxRatePercentages::class);
    $services->alias(VatNumberRegistryInterface::class, ViesVatNumberRegistry::class);

    if ($config['enable_sulu']) {
        $services->load(
            'Yiggle\\FormWizardBundle\\Commerce\\Infrastructure\\Sulu\\',
            '../../src/Commerce/Infrastructure/Sulu/'
        )->exclude(__DIR__ . '/../../src/Commerce/Infrastructure/Sulu/Search/');

        if ($builder->hasExtension('sulu_search')) {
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
            'Yiggle\\FormWizardBundle\\Commerce\\UserInterface\\Controller\\Admin\\',
            '../../src/Commerce/UserInterface/Controller/Admin/'
        );
        // Admin writes are messages on Sulu's bus, which only exists with Sulu.
        $services->load(
            'Yiggle\\FormWizardBundle\\Commerce\\Application\\Admin\\MessageHandler\\',
            '../../src/Commerce/Application/Admin/MessageHandler/'
        );

        $services->alias(CommerceActivityLogInterface::class, SuluCommerceActivityLog::class);
        $services->set(DiscountFormAccess::class);

        $services->get(PaymentProviderValuesProvider::class)->public();
        $services->get(SellerCountryValuesProvider::class)->public();
    }

    $providers = $container->services();

    if ($fakeEnabled) {
        $providers
            ->set(FakePaymentProvider::class)
            ->autowire()
            ->arg('$uriSigner', service('yiggle_form_wizard.uri_signer'))
            ->tag(AsPaymentProvider::TAG, [
                'alias' => FakePaymentProvider::ALIAS,
            ]);
        $providers
            ->set(FakePaymentController::class)
            ->autowire()
            ->autoconfigure()
            ->tag('controller.service_arguments');
    }

    if (class_exists(MollieApiClient::class)) {
        $providers->set('yiggle_form_wizard.mollie_client', MollieApiClient::class)
            ->factory([MollieClientFactory::class, 'create'])
            ->arg('$apiKey', param('yiggle_form_wizard.payment.mollie.api_key'));

        $providers->set(MollieProvider::class)
            ->autowire()
            ->arg('$mollie', service('yiggle_form_wizard.mollie_client'))
            ->arg('$enabled', param('yiggle_form_wizard.payment.mollie.enabled'))
            ->arg('$webhookUrlBase', param('yiggle_form_wizard.payment.mollie.webhook_url_base'))
            ->arg('$apiKey', param('yiggle_form_wizard.payment.mollie.api_key'))
            ->tag(AsPaymentProvider::TAG, [
                'alias' => MollieProvider::ALIAS,
                'label' => 'Mollie',
            ]);
    }

    if (class_exists(\Symfony\Bundle\MakerBundle\Maker\AbstractMaker::class)) {
        $providers->set(MakeWizardPaymentProvider::class)->tag('maker.command');
        $providers->set(MakeWizardOrderLineSource::class)->tag('maker.command');
    }
};
