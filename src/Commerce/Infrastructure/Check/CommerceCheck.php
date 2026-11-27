<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Check;

use Mollie\Api\MollieApiClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Mollie\MollieProvider;
use Yiggle\FormWizardBundle\Shared\Application\Check\CheckResult;
use Yiggle\FormWizardBundle\Shared\Application\Check\SetupCheckInterface;

/**
 * Payment providers match the environment. Only registered while Commerce is enabled.
 *
 * @internal
 */
final readonly class CommerceCheck implements SetupCheckInterface
{
    private const string LABEL = 'Payment providers';

    public function __construct(
        private PaymentProviderRegistryInterface $paymentProviders,
        #[Autowire(param: 'yiggle_form_wizard.payment.mollie.enabled')]
        private ?bool $mollieEnabled,
        #[Autowire(param: 'yiggle_form_wizard.payment.mollie.api_key')]
        private ?string $mollieApiKey,
        #[Autowire(param: 'kernel.debug')]
        private bool $debug,
    ) {
    }

    #[\Override]
    public function check(): array
    {
        if (MollieProvider::isConfigured($this->mollieEnabled, $this->mollieApiKey) && ! class_exists(MollieApiClient::class)) {
            return [CheckResult::error(self::LABEL, 'Mollie is enabled but its client is not installed; run composer require mollie/mollie-api-php.')];
        }

        $enabled = array_keys($this->paymentProviders->enabled());
        if ($enabled === []) {
            return [CheckResult::warning(self::LABEL, 'Commerce is enabled but no payment provider is; forms with a price cannot be paid. Configure yiggle_form_wizard.commerce.payment, or set commerce.enabled: false.')];
        }

        if (! $this->debug && \in_array(FakePaymentProvider::ALIAS, $enabled, true)) {
            return [CheckResult::error(self::LABEL, 'The fake payment provider is enabled outside debug mode, so visitors can mark payments as paid; set yiggle_form_wizard.commerce.payment.fake.enabled: false.')];
        }

        if (\in_array(MollieProvider::ALIAS, $enabled, true) && $this->mollieApiKey !== null) {
            $live = str_starts_with($this->mollieApiKey, 'live_');
            if ($this->debug && $live) {
                return [CheckResult::warning(self::LABEL, 'Mollie uses a live_ API key in debug mode; use a test_ key outside production.')];
            }
            if (! $this->debug && ! $live) {
                return [CheckResult::warning(self::LABEL, 'Mollie does not use a live_ API key outside debug mode; payments are not real.')];
            }
        }

        return [CheckResult::ok(self::LABEL, \sprintf('Enabled: %s.', implode(', ', $enabled)))];
    }
}
