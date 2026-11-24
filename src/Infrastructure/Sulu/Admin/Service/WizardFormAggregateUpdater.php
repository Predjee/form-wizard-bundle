<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Service;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;
use Yiggle\FormWizardBundle\Application\DTO\Admin\WizardFormAggregateInput;
use Yiggle\FormWizardBundle\Application\DTO\Admin\WizardStepFieldInput;
use Yiggle\FormWizardBundle\Application\DTO\Admin\WizardStepInput;
use Yiggle\FormWizardBundle\Application\Exception\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Application\Mail\MailTemplateRegistry;
use Yiggle\FormWizardBundle\Application\Webhook\WebhookUrlPolicy;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Domain\Contract\Factory\WizardFieldFactoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Factory\WizardStepFactoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Factory\WizardStepFieldFactoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFieldInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepFieldInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepInterface;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionSet;
use Yiggle\FormWizardBundle\Domain\Model\Form\AvailabilitySettings;
use Yiggle\FormWizardBundle\Domain\Model\Form\CompletionMessages;
use Yiggle\FormWizardBundle\Domain\Model\Form\MailSettings;
use Yiggle\FormWizardBundle\Domain\Model\Webhook\Webhook;
use Yiggle\FormWizardBundle\Domain\Model\Webhook\WebhookEvent;
use Yiggle\FormWizardBundle\Domain\Notification\MailBranding;
use Yiggle\FormWizardBundle\Domain\Notification\StatusMail;
use Yiggle\FormWizardBundle\Domain\Notification\StatusMailType;

final readonly class WizardFormAggregateUpdater
{
    private const string FIELD_NAME = '/^[A-Za-z0-9_][A-Za-z0-9_-]{0,63}$/D';

    private const array RESERVED_QUERY_PARAMS = ['return_to', 'fw_submission', 'fw_wizard_id', 'fw_sig', 'fw_expires', '_expiration', 'id'];

    public function __construct(
        private EntityManagerInterface $em,
        private WizardStepFactoryInterface $stepFactory,
        private WizardFieldFactoryInterface $fieldFactory,
        private WizardStepFieldFactoryInterface $stepFieldFactory,
        private MailTemplateRegistry $templates = new MailTemplateRegistry(),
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
        $form->setEnabled($input->enabled ?? $form->isEnabled());
        $form->setShowSummary($input->showSummary ?? $form->getShowSummary());
        if ($input->renderVariant !== null) {
            $form->setRenderVariant($input->renderVariant);
        }

        $form->setMailSettings($this->mailSettings($form->getMailSettings(), $input));
        $form->setPaymentSettings($this->paymentSettings($form->getPaymentSettings(), $input));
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

        if ($input->steps !== null) {
            $this->syncSteps($form, array_values($input->steps));
        }
    }

    /**
     * Step ids may come from the admin so conditions can reference steps that are not saved yet.
     */
    private function createStep(string $uuid): WizardStepInterface
    {
        if ($this->em->getRepository(WizardStepInterface::class)->find($uuid) !== null) {
            throw new InvalidWizardDefinition(sprintf('Step id "%s" is already used by another wizard.', $uuid));
        }

        return $this->stepFactory->create($uuid);
    }

    /**
     * @param array<string, mixed>|null $data
     */
    private function conditions(?array $data, string $owner): ?ConditionSet
    {
        if ($data === null || ($data['rules'] ?? []) === []) {
            return null;
        }

        try {
            return ConditionSet::fromArray($data);
        } catch (\InvalidArgumentException $exception) {
            throw new InvalidWizardDefinition(sprintf('The visibility rule of "%s" is incomplete or invalid.', $owner), previous: $exception);
        }
    }

    /**
     * Validates rules on repeatable row fields and choice options, and drops empty ones.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function configWithConditions(array $config, string $owner): array
    {
        foreach (['rowFields', 'options'] as $key) {
            if (! \is_array($config[$key] ?? null)) {
                continue;
            }

            foreach ($config[$key] as $index => $item) {
                if (! \is_array($item)) {
                    continue;
                }

                /** @var array<string, mixed> $item */
                $itemOwner = sprintf('%s / %s', $owner, (string) ($item['label'] ?? $item['name'] ?? $item['value'] ?? $index));
                $item = $this->configWithConditions($item, $itemOwner);
                $conditions = $this->conditions(\is_array($item['conditions'] ?? null) ? $item['conditions'] : null, $itemOwner);

                if ($conditions === null) {
                    unset($item['conditions']);
                } else {
                    $item['conditions'] = $conditions->toArray();
                }

                $config[$key][$index] = $item;
            }
        }

        return $config;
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

            $conditions = $this->conditions(\is_array($block['conditions'] ?? null) ? $block['conditions'] : null, sprintf('text block %d', $index + 1));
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
            ))
            ->withStatusMail(StatusMailType::PaymentFailed, $this->statusMail($current, StatusMailType::PaymentFailed, $input->failedMailEnabled, $input->failedMailSubject, $input->failedMailText))
            ->withStatusMail(StatusMailType::PaymentReminder, $this->statusMail($current, StatusMailType::PaymentReminder, $input->reminderMailEnabled, $input->reminderMailSubject, $input->reminderMailText, $input->reminderMailAfterHours));

        if ($input->receivers !== null) {
            $settings = $settings->withReceivers(array_map(fn ($r): array => array_filter([
                'email' => $r->email,
                'name' => $r->name,
                'receiverType' => $r->receiverType,
                'type' => $r->type,
                'conditions' => $this->conditions($r->conditions, $r->email)?->toArray(),
            ], static fn (mixed $value, string $key): bool => $key !== 'conditions' || $value !== null, \ARRAY_FILTER_USE_BOTH), $input->receivers));
        }

        if ($input->customerTextBlocks !== null) {
            $settings = $settings->withCustomerTextBlocks($this->textBlocks($input->customerTextBlocks));
        }

        return $settings;
    }

    /**
     * Null and invalid values keep what is stored, so a partial save does not reset the payment setup.
     */
    private function paymentSettings(PaymentSettings $current, WizardFormAggregateInput $input): PaymentSettings
    {
        $currency = $input->currency !== null && preg_match('/^[A-Z]{3}$/D', $input->currency) === 1 ? $input->currency : $current->getCurrency();

        return $current
            ->withPaymentMode($input->paymentMode ?? $current->getPaymentMode())
            ->withPaymentProvider($input->paymentProvider)
            ->withCurrency($currency)
            ->withFixedAmount($input->fixedAmount)
            ->withDiscountCodesEnabled($input->discountCodesEnabled ?? $current->isDiscountCodesEnabled())
            ->withShowReceipt($input->showReceipt ?? $current->getShowReceipt());
    }

    private function statusMail(MailSettings $current, StatusMailType $type, ?bool $enabled, ?string $subject, ?string $text, ?int $afterHours = null): StatusMail
    {
        $currentMail = $current->getStatusMail($type);

        return new StatusMail(
            $enabled ?? $currentMail->enabled,
            trim((string) $subject) === '' ? null : $subject,
            trim(strip_tags((string) $text)) === '' ? null : $text,
            $afterHours ?? $currentMail->afterHours,
        );
    }

    /**
     * "default" follows `yiggle_form_wizard.retention.months`, "0" keeps submissions forever.
     */
    private function retentionMonths(?string $choice, ?int $current): ?int
    {
        return match (true) {
            $choice === null => $current,
            $choice === 'default' => null,
            \in_array((int) $choice, WizardFormInterface::RETENTION_CHOICES, true) => (int) $choice,
            default => $current,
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

    private function ensureUuid(?string $id): string
    {
        return ($id !== null && $id !== '') ? $id : Uuid::v7()->toRfc4122();
    }

    /**
     * @param list<WizardStepInput> $stepInputs
     */
    private function syncSteps(WizardFormInterface $form, array $stepInputs): void
    {
        $this->assertUniquePrefillParams($stepInputs);

        /** @var array<string, WizardStepInterface> $existingByUuid */
        $existingByUuid = [];
        foreach ($form->getSteps() as $existingStep) {
            $existingByUuid[$existingStep->getUuid()] = $existingStep;
        }

        /** @var array<string, true> $keep */
        $keep = [];

        foreach ($stepInputs as $index => $stepInput) {
            $stepUuid = $this->ensureUuid($stepInput->id);

            $step = $existingByUuid[$stepUuid] ?? $this->createStep($stepUuid);

            $step->setTitle($stepInput->title);
            $step->setPosition($index);
            $step->setStepInstruction($stepInput->stepInstruction);
            $step->setConditions($this->conditions($stepInput->conditions, $stepInput->title));

            $this->syncFields($step, array_values($stepInput->fields));

            if (! isset($existingByUuid[$stepUuid])) {
                $form->addStep($step);
            }

            $this->em->persist($step);
            $keep[$stepUuid] = true;
        }

        foreach ($form->getSteps() as $existingStep) {
            if (! isset($keep[$existingStep->getUuid()])) {
                $form->removeStep($existingStep);
                $this->em->remove($existingStep);
            }
        }
    }

    /**
     * @param list<WizardStepFieldInput> $fieldInputs
     */
    private function syncFields(WizardStepInterface $step, array $fieldInputs): void
    {
        $this->assertUniqueNames(
            array_map(static fn (WizardStepFieldInput $input): string => $input->name, $fieldInputs),
            $step->getTitle(),
        );
        foreach ($fieldInputs as $fieldInput) {
            $rows = $fieldInput->getExtraData()['rowFields'] ?? null;
            if (\is_array($rows)) {
                $this->assertUniqueNames(
                    array_map(static fn (mixed $row): string => \is_array($row) && \is_scalar($row['name'] ?? null) ? (string) $row['name'] : '', array_values($rows)),
                    $fieldInput->label ?: $fieldInput->name,
                );
            }
        }

        /** @var array<string, WizardStepFieldInterface> $existingByUuid */
        $existingByUuid = [];
        foreach ($step->getStepFields() as $existingSf) {
            $existingByUuid[$existingSf->getUuid()] = $existingSf;
        }

        /** @var array<string, true> $keep */
        $keep = [];

        foreach ($fieldInputs as $index => $fieldInput) {
            $sfUuid = $this->ensureUuid($fieldInput->id);

            $sf = $existingByUuid[$sfUuid] ?? null;

            if ($sf === null) {
                $field = $this->fieldFactory->create();
                $this->em->persist($field);

                $sf = $this->stepFieldFactory->create($step, $field, $sfUuid);
                $step->addStepField($sf);
            } else {
                $field = $sf->getField();
            }

            $this->applyField($field, $fieldInput);

            $sf->setPosition($index);
            $sf->setWidth($fieldInput->width);
            $sf->setRequired($fieldInput->required);
            $sf->setIncludeInAdminMail($fieldInput->includeInAdminMail ?? false);
            $sf->setIncludeInCustomerMail($fieldInput->includeInCustomerMail ?? false);
            $sf->setConditions($this->conditions($fieldInput->conditions, $fieldInput->label ?: $fieldInput->name));

            $this->em->persist($sf);
            $keep[$sfUuid] = true;
        }

        foreach ($step->getStepFields() as $existingSf) {
            if (! isset($keep[$existingSf->getUuid()])) {
                $step->removeStepField($existingSf);
                $this->em->remove($existingSf);
            }
        }
    }

    /**
     * Field names become form names and keys of the stored answers: they must be usable and unique,
     * otherwise the public form breaks or one answer silently overwrites another.
     *
     * @param list<string> $names
     */
    private function assertUniqueNames(array $names, string $owner): void
    {
        $seen = [];
        foreach ($names as $name) {
            if (preg_match(self::FIELD_NAME, $name) !== 1) {
                throw new InvalidWizardDefinition(\sprintf('"%s" in "%s" is not a valid name (key). Use letters, digits, - and _ only, without spaces.', $name, $owner));
            }
            if (isset($seen[$name])) {
                throw new InvalidWizardDefinition(\sprintf('The name (key) "%s" is used more than once in "%s". Every field needs its own name.', $name, $owner));
            }
            $seen[$name] = true;
        }
    }

    /**
     * A link parameter fills exactly one field, and must survive in a URL without encoding.
     *
     * @param list<WizardStepInput> $stepInputs
     */
    private function assertUniquePrefillParams(array $stepInputs): void
    {
        $seen = [];
        foreach ($stepInputs as $stepInput) {
            foreach ($stepInput->fields as $fieldInput) {
                $param = $fieldInput->getExtraData()['prefillParam'] ?? null;
                if (! \is_string($param) || trim($param) === '') {
                    continue;
                }
                $param = trim($param);
                if (preg_match(self::FIELD_NAME, $param) !== 1 || \in_array($param, self::RESERVED_QUERY_PARAMS, true)) {
                    throw new InvalidWizardDefinition(\sprintf('"%s" cannot be used as a name in the link. Use letters, digits, - and _ only, without spaces.', $param));
                }
                if (isset($seen[$param])) {
                    throw new InvalidWizardDefinition(\sprintf('The name in the link "%s" is used by more than one field. Every field needs its own name.', $param));
                }
                $seen[$param] = true;
            }
        }
    }

    private function applyField(WizardFieldInterface $field, WizardStepFieldInput $input): void
    {
        $field->setName($input->name);
        $field->setLabel($input->label);
        $field->setType($input->type);
        $field->setConfig($this->configWithConditions($input->getExtraData(), $input->label ?: $input->name));
    }
}
