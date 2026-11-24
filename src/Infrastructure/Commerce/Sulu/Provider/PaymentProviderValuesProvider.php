<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Commerce\Sulu\Provider;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Application\Commerce\Payment\PaymentProviderRegistry;

readonly class PaymentProviderValuesProvider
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
        foreach ($providers as $provider) {
            $values[] = [
                'name' => $provider->getAlias(),
                'title' => $this->title($provider->getAlias()),
            ];
        }
        return $values;
    }

    private function title(string $alias): string
    {
        $key = 'yiggle_form_wizard.admin.payment_provider.' . $alias;
        $title = $this->translator->trans($key, [], 'admin');

        return $title === $key ? ucfirst($alias) : $title;
    }
}
