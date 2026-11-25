<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistry;

/**
 * @internal
 */
final readonly class PaymentProviderValuesProvider
{
    public function __construct(
        private PaymentProviderRegistry $registry,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return array<int<0, max>, array<string, string>>
     */
    public function getValues(): array
    {
        $providers = $this->registry->all();
        $values = [];
        foreach (array_keys($providers) as $alias) {
            $values[] = [
                'name' => $alias,
                'title' => $this->title($alias),
            ];
        }
        return $values;
    }

    private function title(string $alias): string
    {
        $key = 'yiggle_form_wizard.commerce.payment_provider.' . $alias;
        $title = $this->translator->trans($key, [], 'admin');

        return $title === $key ? ucfirst($alias) : $title;
    }
}
