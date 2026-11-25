<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Payment;

/**
 * @internal
 */
interface PaymentProviderRegistryInterface
{
    /**
     * @return array<string, PaymentProviderInterface>
     */
    public function enabled(): array;

    public function hasEnabledProviders(): bool;

    public function get(string $alias): PaymentProviderInterface;

    /**
     * @return array<string, PaymentProviderInterface>
     */
    public function all(): array;
}
