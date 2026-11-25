<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAdminSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * The payment fields of the form admin (mode, provider, currency, fixed amount, discount codes, receipt).
 *
 * @internal
 */
final readonly class PaymentSettingsAdminSection implements WizardFormAdminSectionInterface
{
    private const string CURRENCY = '/^[A-Z]{3}$/D';

    public function __construct(
        private FormPaymentSettingsRepositoryInterface $settings,
    ) {
    }

    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        $settings = $this->settings->settingsFor($form);

        return [
            'paymentMode' => $settings->getPaymentMode()->value,
            'paymentProvider' => $settings->getPaymentProvider(),
            'currency' => $settings->getCurrency(),
            'fixedAmount' => $settings->getFixedAmount(),
            'discountCodesEnabled' => $settings->isDiscountCodesEnabled(),
            'showReceipt' => $settings->getShowReceipt(),
        ];
    }

    /**
     * Missing and invalid mode, currency and flags keep what is stored, so a partial save does not reset the
     * payment setup. Provider and fixed amount follow the payload, as the admin always sends them.
     */
    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $current = $this->settings->settingsFor($form);
        $mode = \is_string($payload['paymentMode'] ?? null) ? PaymentMode::tryFrom($payload['paymentMode']) : null;
        $currency = $payload['currency'] ?? null;
        $provider = $payload['paymentProvider'] ?? null;
        $fixedAmount = $payload['fixedAmount'] ?? null;

        try {
            $settings = $current
                ->withPaymentMode($mode ?? $current->getPaymentMode())
                ->withPaymentProvider(\is_string($provider) ? $provider : null)
                ->withCurrency(\is_string($currency) && preg_match(self::CURRENCY, $currency) === 1 ? $currency : $current->getCurrency())
                ->withFixedAmount(\is_scalar($fixedAmount) ? (string) $fixedAmount : null)
                ->withDiscountCodesEnabled(self::flag($payload, 'discountCodesEnabled') ?? $current->isDiscountCodesEnabled())
                ->withShowReceipt(self::flag($payload, 'showReceipt') ?? $current->getShowReceipt());
        } catch (\InvalidArgumentException $exception) {
            throw new InvalidWizardDefinition($exception->getMessage(), 0, $exception);
        }

        $this->settings->save($form, $settings);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function flag(array $payload, string $key): ?bool
    {
        return \is_bool($payload[$key] ?? null) ? $payload[$key] : null;
    }
}
