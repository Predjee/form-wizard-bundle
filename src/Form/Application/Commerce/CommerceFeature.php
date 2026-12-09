<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Commerce;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * Single answer to "does commerce play a part here", so admin, export, mails, webhooks and the
 * frontend hide payment data the same way when `yiggle_hive.commerce.enabled` is false.
 *
 * @internal
 */
final readonly class CommerceFeature
{
    public const string DEFAULT_CURRENCY = 'EUR';

    public function __construct(
        #[Autowire(param: 'yiggle_hive.commerce.enabled')]
        private bool $enabled,
        private ?FormPaymentProfileInterface $profile = null,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * True when the form has prices (ADR 025). Without commerce no form costs money.
     */
    public function costsMoney(WizardFormInterface $form): bool
    {
        return $this->profile()?->costsMoney($form) ?? false;
    }

    /**
     * True when the form collects a payment online. A payment mode stored while commerce was enabled is ignored
     * once it is disabled.
     */
    public function collectsPayment(WizardFormInterface $form): bool
    {
        return $this->profile()?->collectsPayment($form) ?? false;
    }

    /**
     * ISO 4217 code that prices of the form are shown in.
     */
    public function currency(WizardFormInterface $form): string
    {
        return $this->profile()?->currency($form) ?? self::DEFAULT_CURRENCY;
    }

    /**
     * True when the form shows a live receipt next to its steps.
     */
    public function showsReceipt(WizardFormInterface $form): bool
    {
        return $this->profile()?->showsReceipt($form) ?? false;
    }

    private function profile(): ?FormPaymentProfileInterface
    {
        return $this->enabled ? $this->profile : null;
    }
}
