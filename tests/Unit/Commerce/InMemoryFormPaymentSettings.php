<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;

final class InMemoryFormPaymentSettings implements FormPaymentSettingsRepositoryInterface
{
    /**
     * @var \WeakMap<WizardFormInterface, PaymentSettings>
     */
    private \WeakMap $settings;

    public function __construct()
    {
        $this->settings = new \WeakMap();
    }

    /**
     * Shorthand for tests: stores the settings and returns the repository.
     */
    public static function with(WizardFormInterface $form, PaymentSettings $settings): self
    {
        $repository = new self();
        $repository->save($form, $settings);

        return $repository;
    }

    #[\Override]
    public function settingsFor(WizardFormInterface $form): PaymentSettings
    {
        return $this->settings[$form] ?? new PaymentSettings();
    }

    #[\Override]
    public function save(WizardFormInterface $form, PaymentSettings $settings): void
    {
        $this->settings[$form] = $settings;
    }
}
