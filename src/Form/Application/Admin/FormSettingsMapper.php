<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

use Symfony\Component\Uid\Uuid;
use Yiggle\FormWizardBundle\Form\Application\Mail\MailTemplateRegistry;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Mail\MailBranding;
use Yiggle\FormWizardBundle\Form\Domain\Model\AvailabilitySettings;
use Yiggle\FormWizardBundle\Form\Domain\Model\CompletionMessages;
use Yiggle\FormWizardBundle\Form\Domain\Model\MailSettings;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\Webhook;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookEvent;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookUrlPolicy;

/**
 * Maps the admin editor's form settings (publication, availability, completion texts, mails, webhooks)
 * onto the form. A null input keeps the stored value.
 *
 * @internal
 */
final readonly class FormSettingsMapper
{
    public function __construct(
        private MailTemplateRegistry $templates = new MailTemplateRegistry(),
        private AdminConditionParser $conditions = new AdminConditionParser(),
    ) {
    }

    public function apply(WizardFormInterface $form, WizardFormAggregateInput $input): void
    {
        $form->setTitle($input->title);

        // null = keep existing
        $form->setPublished($input->published ?? $form->isPublished());
        if ($input->webhooks !== null) {
            $form->setWebhooks($this->webhooks($input->webhooks, $form->getWebhooks()));
        }
        $form->setRetentionMonths($this->retentionMonths($input->retentionMonths, $form->getRetentionMonths()));
        $form->setCaptchaEnabled($input->captchaEnabled ?? $form->isCaptchaEnabled());
        $form->setLocale($this->locale($input->locale, $form->getLocale()));
        $form->setEnabled($input->enabled ?? $form->isEnabled());
        $form->setShowSummary($input->showSummary ?? $form->getShowSummary());
        if ($input->renderVariant !== null) {
            $form->setRenderVariant($input->renderVariant);
        }

        $form->setMailSettings($this->mailSettings($form->getMailSettings(), $input));
        $form->setAvailabilitySettings(new AvailabilitySettings(
            $input->maxRegistrations !== null && $input->maxRegistrations > 0 ? $input->maxRegistrations : null,
            $this->dateTime($input->openUntil),
            trim(strip_tags((string) $input->closedMessage)) === '' ? null : $input->closedMessage,
        ));
        $form->setCompletionMessages(new CompletionMessages(
            $input->submitLabel,
            $input->successTitle,
            $input->successText,
            $input->successLink,
            $input->paymentPendingTitle,
            $input->paymentPendingText,
            $input->paymentFailedTitle,
            $input->paymentFailedText,
        ));
    }

    /**
     * @param list<array<string, mixed>> $blocks
     * @return list<array{text: string, conditions?: array<string, mixed>}>
     */
    private function textBlocks(array $blocks): array
    {
        $result = [];
        foreach ($blocks as $index => $block) {
            $text = \is_string($block['text'] ?? null) ? $block['text'] : '';
            if (trim(strip_tags($text)) === '') {
                continue;
            }

            $conditions = $this->conditions->parse(\is_array($block['conditions'] ?? null) ? $block['conditions'] : null, sprintf('text block %d', $index + 1));
            $result[] = $conditions === null ? [
                'text' => $text,
            ] : [
                'text' => $text,
                'conditions' => $conditions->toArray(),
            ];
        }

        return $result;
    }

    private function mailSettings(MailSettings $current, WizardFormAggregateInput $input): MailSettings
    {
        $settings = $current
            ->withSubject($input->subject)
            ->withCustomerSubject($input->customerSubject)
            ->withFromEmail($input->fromEmail)
            ->withFromName($input->fromName)
            ->withMailTextAdmin($input->mailTextAdmin)
            ->withMailTextCustomer($input->mailTextCustomer)
            ->withCustomerEmailToField($input->customerEmailToField)
            ->withDisableAdminMails($input->disableAdminMails ?? $current->isDisableAdminMails())
            ->withDisableCustomerMails($input->disableCustomerMails ?? $current->isDisableCustomerMails())
            ->withIncludeFormCopyInAdminMail($input->includeFormCopyInAdminMail ?? $current->isIncludeFormCopyInAdminMail())
            ->withIncludeFormCopyInCustomerMail($input->includeFormCopyInCustomerMail ?? $current->isIncludeFormCopyInCustomerMail())
            ->withIncludeReceiptInAdminMail($input->includeReceiptInAdminMail ?? $current->isIncludeReceiptInAdminMail())
            ->withIncludeReceiptInCustomerMail($input->includeReceiptInCustomerMail ?? $current->isIncludeReceiptInCustomerMail())
            ->withMailBranding(new MailBranding(
                $input->mailBrandColor,
                \is_int($input->mailLogo['id'] ?? null) ? $input->mailLogo['id'] : null,
                $input->mailFooterText,
                $this->templates->has($input->mailTemplate) ? $input->mailTemplate : null,
            ));

        if ($input->receivers !== null) {
            $settings = $settings->withReceivers(array_values(array_map(function ($r): array {
                $receiver = [
                    'email' => $r->email,
                    'name' => $r->name,
                    'receiverType' => $r->receiverType,
                    'type' => $r->type,
                ];
                $conditions = $this->conditions->parse($r->conditions, $r->email)?->toArray();

                return $conditions === null ? $receiver : $receiver + [
                    'conditions' => $conditions,
                ];
            }, $input->receivers)));
        }

        if ($input->customerTextBlocks !== null) {
            $settings = $settings->withCustomerTextBlocks($this->textBlocks($input->customerTextBlocks));
        }

        return $settings;
    }

    /**
     * "default" follows `yiggle_form_wizard.retention.months`, "0" keeps submissions forever.
     */
    private function retentionMonths(int|string|null $choice, ?int $current): ?int
    {
        return match (true) {
            $choice === null => $current,
            $choice === 'default' => null,
            is_numeric($choice) && \in_array((int) $choice, WizardFormInterface::RETENTION_CHOICES, true) => (int) $choice,
            default => $current,
        };
    }

    /**
     * "default" (or empty) follows the application's default locale.
     */
    private function locale(?string $choice, ?string $current): ?string
    {
        return match (true) {
            $choice === null => $current,
            $choice === 'default', trim($choice) === '' => null,
            preg_match('/^[a-z]{2,3}(?:_[a-z0-9]{2,8})*$/i', $choice) === 1 => $choice,
            default => throw new InvalidWizardDefinition(\sprintf('"%s" is not a language.', $choice)),
        };
    }

    private function dateTime(?string $value): ?\DateTimeImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw new InvalidWizardDefinition(\sprintf('"%s" is not a valid date and time.', $value));
        }
    }

    /**
     * Secrets are generated here and never taken from the request, so an editor cannot choose a weak one.
     *
     * @param list<array<string, mixed>> $inputs
     * @param list<Webhook> $existing
     * @return list<Webhook>
     */
    private function webhooks(array $inputs, array $existing): array
    {
        $secrets = [];
        foreach ($existing as $webhook) {
            $secrets[$webhook->id] = $webhook->secret;
        }

        $webhooks = [];
        foreach ($inputs as $input) {
            $url = \is_string($input['url'] ?? null) ? trim($input['url']) : '';
            if ($url === '') {
                continue;
            }
            if (! WebhookUrlPolicy::isAllowed($url)) {
                throw new InvalidWizardDefinition(\sprintf('"%s" cannot be used for a webhook: use an https address on the internet.', $url));
            }

            $events = [];
            foreach (\is_array($input['events'] ?? null) ? $input['events'] : [] as $event) {
                $known = \is_string($event) ? WebhookEvent::tryFrom($event) : null;
                if ($known !== null) {
                    $events[] = $known;
                }
            }
            if ($events === []) {
                throw new InvalidWizardDefinition(\sprintf('Choose when the webhook "%s" is called.', $url));
            }

            $id = \is_string($input['id'] ?? null) && isset($secrets[$input['id']]) ? $input['id'] : Uuid::v7()->toRfc4122();
            $webhooks[] = new Webhook($id, $url, array_values(array_unique($events, \SORT_REGULAR)), $secrets[$id] ?? bin2hex(random_bytes(32)));
        }

        return $webhooks;
    }
}
