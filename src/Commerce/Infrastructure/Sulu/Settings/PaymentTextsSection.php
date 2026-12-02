<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsMapperSection;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;

/**
 * What visitors see while a payment is pending and after it failed.
 *
 * @internal
 */
final readonly class PaymentTextsSection extends FormSettingsMapperSection
{
    #[\Override]
    public static function key(): string
    {
        return 'commerce.payment_texts';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['paymentPendingTitle', 'paymentPendingText', 'paymentFailedTitle', 'paymentFailedText'];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::PAYMENT;
    }

    #[\Override]
    public function position(): int
    {
        return 200;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('yiggle_form_wizard.commerce.payment_texts.title')
            ->help('yiggle_form_wizard.commerce.payment_texts.info');
        $section->text('paymentPendingTitle', 'yiggle_form_wizard.commerce.payment_pending_title');
        $section->textArea('paymentPendingText', 'yiggle_form_wizard.commerce.payment_pending_text');
        $section->text('paymentFailedTitle', 'yiggle_form_wizard.commerce.payment_failed_title');
        $section->textArea('paymentFailedText', 'yiggle_form_wizard.commerce.payment_failed_text');
    }
}
