<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Console;

use Symfony\Component\Console\Style\SymfonyStyle;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Form\Application\Debug\DebugSectionInterface;

/**
 * @internal
 */
final readonly class PaymentProvidersDebugSection implements DebugSectionInterface
{
    public function __construct(
        private PaymentProviderRegistryInterface $paymentProviders,
    ) {
    }

    #[\Override]
    public function render(SymfonyStyle $io): void
    {
        $io->section('Payment providers');
        $enabled = $this->paymentProviders->enabled();
        $rows = [];
        foreach ($this->paymentProviders->all() as $alias => $provider) {
            $rows[] = [$alias, $provider::class, isset($enabled[$alias]) ? 'yes' : ''];
        }
        $io->table(['Alias', 'Class', 'Enabled'], $rows);
    }
}
