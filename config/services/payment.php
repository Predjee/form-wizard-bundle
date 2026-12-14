<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Mollie\Api\MollieApiClient;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Form\Application\Pricing\FormPaymentProfileInterface;
use Yiggle\Hive\Ordering\Application\Admin\Inbox\RefundedSubmissionsInterface;
use Yiggle\Hive\Payment\Application\Admin\Inbox\ChargedBackSubmissionsInterface;
use Yiggle\Hive\Payment\Application\AsPaymentProvider;
use Yiggle\Hive\Payment\Application\Export\LatestPaymentStatusesInterface;
use Yiggle\Hive\Payment\Application\FormPaymentProfile;
use Yiggle\Hive\Payment\Application\PaymentCompletionGate;
use Yiggle\Hive\Payment\Application\PaymentInitiator;
use Yiggle\Hive\Payment\Application\PaymentInitiatorInterface;
use Yiggle\Hive\Payment\Application\PaymentProviderRegistry;
use Yiggle\Hive\Payment\Application\PaymentProviderRegistryInterface;
use Yiggle\Hive\Payment\Application\PaymentRetryUrlGeneratorInterface;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsStoreInterface;
use Yiggle\Hive\Payment\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\Hive\Payment\Domain\Repository\SubmissionPaymentStoreInterface;
use Yiggle\Hive\Payment\Infrastructure\Doctrine\FormPaymentSettingsRepository;
use Yiggle\Hive\Payment\Infrastructure\Doctrine\SubmissionPaymentRepository;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentController;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Payment\Infrastructure\Maker\MakePaymentProvider;
use Yiggle\Hive\Payment\Infrastructure\Mollie\MollieClientFactory;
use Yiggle\Hive\Payment\Infrastructure\Mollie\MollieProvider;
use Yiggle\Hive\Payment\Infrastructure\Sulu\PaymentProviderValuesProvider;
use Yiggle\Hive\Payment\Infrastructure\Symfony\PaymentRetryUrlGenerator;
use Yiggle\Hive\Shared\Infrastructure\Symfony\Routing\ModuleRoutes;
use Yiggle\Hive\Submission\Application\Completion\CompletionGateInterface;

/*
 * Payment context: payment attempts and the providers that take them. Registers nothing while
 * yiggle_hive.commerce.enabled is false.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /**
     * @var array{
     *     enable_sulu: bool,
     *     commerce: array{
     *         enabled: bool,
     *         payment: array{mollie: array{enabled: ?bool, api_key: ?string, webhook_url_base: ?string}, fake: array{enabled: ?bool}},
     *     },
     * } $config
     */
    $config = $builder->getParameter('yiggle_hive.config');
    if (! $config['commerce']['enabled']) {
        return;
    }

    $payment = $config['commerce']['payment'];
    $fakeEnabled = $payment['fake']['enabled'] ?? (bool) $builder->getParameter('kernel.debug');

    ModuleRoutes::add($builder, website: [
        '@YiggleHiveBundle/src/Payment/UserInterface/Controller/Website/',
        ...($fakeEnabled ? ['@YiggleHiveBundle/src/Payment/Infrastructure/Fake/'] : []),
    ]);

    // Null decides at runtime: the API key is usually an env placeholder, which is never empty at compile time.
    $builder->setParameter('yiggle_hive.payment.mollie.enabled', $payment['mollie']['enabled']);
    $builder->setParameter('yiggle_hive.payment.mollie.api_key', $payment['mollie']['api_key']);
    $builder->setParameter('yiggle_hive.payment.mollie.webhook_url_base', $payment['mollie']['webhook_url_base']);

    $builder->registerAttributeForAutoconfiguration(
        AsPaymentProvider::class,
        static function (ChildDefinition $definition, AsPaymentProvider $attribute): void {
            $definition->addTag(AsPaymentProvider::TAG, [
                'alias' => $attribute->alias,
            ]);
        }
    );

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    // Providers (Fake, Mollie), the maker and the Sulu admin parts have their own conditional registration.
    $services->load('Yiggle\\Hive\\Payment\\', '../../src/Payment/')
        ->exclude([
            __DIR__ . '/../../src/Payment/Domain/',
            __DIR__ . '/../../src/Payment/Infrastructure/Fake/',
            __DIR__ . '/../../src/Payment/Infrastructure/Maker/',
            __DIR__ . '/../../src/Payment/Infrastructure/Mollie/',
            __DIR__ . '/../../src/Payment/Infrastructure/Sulu/',
        ]);

    $services->set(PaymentProviderRegistry::class)->public();

    $services->alias(PaymentProviderRegistryInterface::class, PaymentProviderRegistry::class);
    $services->alias(FormPaymentProfileInterface::class, FormPaymentProfile::class);
    $services->alias(PaymentInitiatorInterface::class, PaymentInitiator::class);
    $services->alias(PaymentRetryUrlGeneratorInterface::class, PaymentRetryUrlGenerator::class);
    $services->alias(FormPaymentSettingsRepositoryInterface::class, FormPaymentSettingsRepository::class);
    $services->alias(FormPaymentSettingsStoreInterface::class, FormPaymentSettingsRepository::class);
    $services->alias(SubmissionPaymentRepositoryInterface::class, SubmissionPaymentRepository::class);
    $services->alias(SubmissionPaymentStoreInterface::class, SubmissionPaymentRepository::class);
    $services->alias(LatestPaymentStatusesInterface::class, SubmissionPaymentRepository::class);
    $services->alias(RefundedSubmissionsInterface::class, SubmissionPaymentRepository::class);
    $services->alias(ChargedBackSubmissionsInterface::class, SubmissionPaymentRepository::class);
    $services->alias(CompletionGateInterface::class, PaymentCompletionGate::class);

    if ($config['enable_sulu']) {
        $services->load('Yiggle\\Hive\\Payment\\Infrastructure\\Sulu\\', '../../src/Payment/Infrastructure/Sulu/');
        $services->get(PaymentProviderValuesProvider::class)->public();
    }

    $providers = $container->services();

    if ($fakeEnabled) {
        $providers
            ->set(FakePaymentProvider::class)
            ->autowire()
            ->arg('$uriSigner', service('yiggle_hive.uri_signer'))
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
        $providers->set('yiggle_hive.mollie_client', MollieApiClient::class)
            ->factory([MollieClientFactory::class, 'create'])
            ->arg('$apiKey', param('yiggle_hive.payment.mollie.api_key'));

        $providers->set(MollieProvider::class)
            ->autowire()
            ->arg('$mollie', service('yiggle_hive.mollie_client'))
            ->arg('$enabled', param('yiggle_hive.payment.mollie.enabled'))
            ->arg('$webhookUrlBase', param('yiggle_hive.payment.mollie.webhook_url_base'))
            ->arg('$apiKey', param('yiggle_hive.payment.mollie.api_key'))
            ->tag(AsPaymentProvider::TAG, [
                'alias' => MollieProvider::ALIAS,
                'label' => 'Mollie',
            ]);
    }

    if (class_exists(\Symfony\Bundle\MakerBundle\Maker\AbstractMaker::class)) {
        $providers->set(MakePaymentProvider::class)->tag('maker.command');
    }
};
