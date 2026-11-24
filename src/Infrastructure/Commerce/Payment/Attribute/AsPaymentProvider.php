<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Commerce\Payment\Attribute;

/**
 * Registers a payment provider under its alias, e.g. `#[AsPaymentProvider('stripe')]`. The alias is part of the
 * webhook URL and stored with each payment, so it must not change once payments use it.
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsPaymentProvider
{
    public const string TAG = 'yiggle_form_wizard.payment_provider';

    public function __construct(
        public string $alias,
    ) {
    }
}
