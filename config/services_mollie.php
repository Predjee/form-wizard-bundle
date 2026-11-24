<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Mollie\Api\MollieApiClient;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Mollie\MollieClientFactory;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Mollie\MollieProvider;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Symfony\AsPaymentProvider;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('yiggle_form_wizard.mollie_client', MollieApiClient::class)
        ->factory([MollieClientFactory::class, 'create'])
        ->arg('$apiKey', param('yiggle_form_wizard.payment.mollie.api_key'));

    $services->set(MollieProvider::class)
        ->autowire()
        ->arg('$mollie', service('yiggle_form_wizard.mollie_client'))
        ->arg('$enabled', param('yiggle_form_wizard.payment.mollie.enabled'))
        ->arg('$webhookUrlBase', param('yiggle_form_wizard.payment.mollie.webhook_url_base'))
        ->tag(AsPaymentProvider::TAG, [
            'alias' => MollieProvider::ALIAS,
            'label' => 'Mollie',
        ]);
};
