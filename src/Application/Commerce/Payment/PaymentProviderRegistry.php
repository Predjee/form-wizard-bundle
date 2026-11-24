<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Commerce\Payment;

use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Contracts\Service\ServiceProviderInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Payment\PaymentProviderInterface;

/**
 * @internal Payment providers by alias, instantiated on first use.
 */
final readonly class PaymentProviderRegistry implements PaymentProviderRegistryInterface
{
    /**
     * @param ServiceProviderInterface<PaymentProviderInterface> $providers
     */
    public function __construct(
        #[AutowireLocator('yiggle_form_wizard.payment_provider', indexAttribute: 'alias')]
        private ServiceProviderInterface $providers,
    ) {
    }

    #[\Override]
    public function enabled(): array
    {
        return array_filter(
            $this->all(),
            static fn (PaymentProviderInterface $p): bool => $p->isEnabled()
        );
    }

    #[\Override]
    public function hasEnabledProviders(): bool
    {
        return $this->enabled() !== [];
    }

    #[\Override]
    public function get(string $alias): PaymentProviderInterface
    {
        if (! $this->providers->has($alias)) {
            throw new \InvalidArgumentException(\sprintf('Unknown payment provider "%s".', $alias));
        }

        return $this->providers->get($alias);
    }

    #[\Override]
    public function all(): array
    {
        $providers = [];
        foreach (array_keys($this->providers->getProvidedServices()) as $alias) {
            $providers[$alias] = $this->providers->get($alias);
        }

        return $providers;
    }
}
