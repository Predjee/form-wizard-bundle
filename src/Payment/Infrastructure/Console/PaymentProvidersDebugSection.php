<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Infrastructure\Console;

use Symfony\Component\Console\Style\SymfonyStyle;
use Yiggle\Hive\Form\Application\Debug\DebugSectionInterface;
use Yiggle\Hive\Payment\Application\PaymentProviderRegistryInterface;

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
