<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Sulu\Settings;

use Yiggle\Hive\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Admin\Settings\SecuredFormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * What visitors see while a payment is pending and after it failed.
 *
 * @internal
 */
final readonly class PaymentTextsSection implements SecuredFormSettingsSectionInterface, FormSettingsSummaryInterface
{
    #[\Override]
    public function securityContext(): string
    {
        return CommerceAdminKeys::SECURITY_CONTEXT;
    }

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
    public function isAvailable(): bool
    {
        return true;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('yiggle_hive.commerce.payment_texts.title')
            ->help('yiggle_hive.commerce.payment_texts.info');
        $section->text('paymentPendingTitle', 'yiggle_hive.commerce.payment_pending_title')->visibleIf(PaymentConditions::ONLINE);
        $section->textArea('paymentPendingText', 'yiggle_hive.commerce.payment_pending_text')->visibleIf(PaymentConditions::ONLINE);
        $section->text('paymentFailedTitle', 'yiggle_hive.commerce.payment_failed_title')->visibleIf(PaymentConditions::ONLINE);
        $section->textArea('paymentFailedText', 'yiggle_hive.commerce.payment_failed_text')->visibleIf(PaymentConditions::ONLINE);
    }

    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        $messages = $form->getCompletionMessages();

        return [
            'paymentPendingTitle' => $messages->getPaymentPendingTitle(),
            'paymentPendingText' => $messages->getPaymentPendingText(),
            'paymentFailedTitle' => $messages->getPaymentFailedTitle(),
            'paymentFailedText' => $messages->getPaymentFailedText(),
        ];
    }

    #[\Override]
    public function summary(WizardFormInterface $form): SettingsSummary
    {
        $messages = $form->getCompletionMessages();
        $texts = [
            $messages->getPaymentPendingTitle(),
            $messages->getPaymentPendingText(),
            $messages->getPaymentFailedTitle(),
            $messages->getPaymentFailedText(),
        ];

        return new SettingsSummary('yiggle_hive.commerce.payment_texts.summary', [
            'count' => \count(array_filter($texts, static fn (?string $text): bool => trim($text ?? '') !== '')),
        ]);
    }

    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $values = new SettingsPayload($payload);
        $messages = $form->getCompletionMessages();

        $form->setCompletionMessages($messages
            ->withPaymentPendingTitle($values->stringOr('paymentPendingTitle', $messages->getPaymentPendingTitle()))
            ->withPaymentPendingText($values->stringOr('paymentPendingText', $messages->getPaymentPendingText()))
            ->withPaymentFailedTitle($values->stringOr('paymentFailedTitle', $messages->getPaymentFailedTitle()))
            ->withPaymentFailedText($values->stringOr('paymentFailedText', $messages->getPaymentFailedText())));
    }
}
