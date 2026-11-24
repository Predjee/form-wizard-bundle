<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Notification;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Application\Contract\CustomerMailerInterface;
use Yiggle\FormWizardBundle\Application\Contract\FileDownloadUrlGeneratorInterface;
use Yiggle\FormWizardBundle\Application\Contract\MailContextProviderInterface;
use Yiggle\FormWizardBundle\Application\Contract\StatusMailerInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardFileStorageInterface;
use Yiggle\FormWizardBundle\Application\Mail\MailBrandingResolver;
use Yiggle\FormWizardBundle\Application\Mail\MailTemplateRegistry;
use Yiggle\FormWizardBundle\Application\Mail\MailTemplateRenderer;
use Yiggle\FormWizardBundle\Application\Service\CommerceFeature;
use Yiggle\FormWizardBundle\Domain\Contract\WizardNotifierInterface;
use Yiggle\FormWizardBundle\Domain\Model\File\FileReference;
use Yiggle\FormWizardBundle\Domain\Notification\LifecycleMailTypeInterface;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FileUploadAdminMail;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\FormWizardBundle\Submission\Application\FieldValue\FieldValueMapperInterface;
use Yiggle\FormWizardBundle\Submission\Application\Security\AttemptLimiter;
use Yiggle\FormWizardBundle\Submission\Application\Security\UrlOrigin;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

#[AutoconfigureTag('yiggle_form_wizard.wizard_notifier')]
final readonly class EmailNotifier implements WizardNotifierInterface, StatusMailerInterface, CustomerMailerInterface
{
    private const string REPEATABLE_GROUP = 'wizard_repeatable_group';

    private const string TRANSLATION_DOMAIN = 'yiggle_form_wizard';

    /**
     * @param iterable<MailContextProviderInterface> $contextProviders
     */
    public function __construct(
        private MailerInterface $mailer,
        private FieldValueMapperInterface $fieldValueMapper,
        private TranslatorInterface $translator,
        #[Autowire(param: 'yiggle_form_wizard.notifiers.email.default_from_email')]
        private string $defaultFromEmail,
        #[Autowire(param: 'yiggle_form_wizard.notifiers.email.default_from_name')]
        private string $defaultFromName,
        private ConditionEvaluatorInterface $conditionEvaluator,
        private PriceCalculatorInterface $priceCalculator,
        private MailTemplateRenderer $templateRenderer = new MailTemplateRenderer(),
        private MailBrandingResolver $branding = new MailBrandingResolver(new MailTemplateRegistry()),
        private ?WizardFileStorageInterface $files = null,
        private ?FileDownloadUrlGeneratorInterface $downloads = null,
        private ?AttemptLimiter $limiter = null,
        #[Autowire(param: 'yiggle_form_wizard.spam_protection.max_customer_mails')]
        private int $maxCustomerMails = 0,
        #[Autowire(param: 'yiggle_form_wizard.spam_protection.interval')]
        private int $interval = 3600,
        private LoggerInterface $logger = new NullLogger(),
        private CommerceFeature $commerce = new CommerceFeature(true),
        #[AutowireIterator(MailContextProviderInterface::TAG)]
        private iterable $contextProviders = [],
    ) {
    }

    #[\Override]
    public function supports(WizardFormInterface $wizard): bool
    {
        return ! ($wizard->getMailSettings()->isDisableCustomerMails() && $wizard->getMailSettings()->isDisableAdminMails());
    }

    #[\Override]
    public function notify(WizardFormInterface $wizard, WizardSubmissionInterface $submission): void
    {
        if (! $wizard->getMailSettings()->isDisableAdminMails()) {
            $this->sendAdminMail($wizard, $submission);
        }

        if (! $wizard->getMailSettings()->isDisableCustomerMails() && $this->mayMailCustomer($wizard, $submission)) {
            $this->mailCustomer($wizard, $submission);
        }
    }

    #[\Override]
    public function customerAddress(WizardSubmissionInterface $submission): ?string
    {
        return $this->customerEmail($submission->getForm(), $submission);
    }

    public function sendStatusMail(WizardSubmissionInterface $submission, LifecycleMailTypeInterface $type): bool
    {
        $wizard = $submission->getForm();
        $customerEmail = $this->customerEmail($wizard, $submission);
        if ($customerEmail === null) {
            return false;
        }

        $settings = $wizard->getMailSettings()->getStatusMail($type);
        $defaults = 'yiggle_form_wizard.email.status_mail.' . $type->key();
        $email = $this->createBaseEmail($wizard, $submission, false, [
            'subject' => $settings->subject ?? $this->translator->trans($defaults . '.subject', [], 'yiggle_form_wizard'),
            'text' => $settings->text ?? '<p>' . htmlspecialchars($this->translator->trans($defaults . '.text', [
                '%form%' => $wizard->getTitle(),
            ], 'yiggle_form_wizard')) . '</p>',
        ]);
        if (! $email) {
            return false;
        }

        $email->to($customerEmail);
        $this->mailer->send($email);

        return true;
    }

    /**
     * Sends the mail to us and the mail to the customer for the given sample submission to one address.
     *
     * @return int the number of mails sent
     */
    public function sendTestMails(WizardSubmissionInterface $sample, string $to): int
    {
        $wizard = $sample->getForm();
        $sent = 0;
        foreach ([true, false] as $isAdmin) {
            $email = $this->createBaseEmail($wizard, $sample, $isAdmin);
            if ($email === null) {
                continue;
            }

            $email->to($to)->subject('[Test] ' . $email->getSubject());
            $this->mailer->send($email);
            ++$sent;
        }

        return $sent;
    }

    #[\Override]
    public function sendCustomerMail(WizardSubmissionInterface $submission): bool
    {
        return $this->mailCustomer($submission->getForm(), $submission);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function visibleData(WizardFormInterface $wizard, WizardSubmissionInterface $submission): array
    {
        $data = $submission->getData();

        return $this->conditionEvaluator->visibleFields($wizard, $data)->filter($data);
    }

    private function sendAdminMail(WizardFormInterface $wizard, WizardSubmissionInterface $submission): void
    {
        $email = $this->createBaseEmail($wizard, $submission, true);
        if (! $email) {
            return;
        }

        $customerEmail = $this->customerEmail($wizard, $submission);
        if ($customerEmail !== null) {
            $email->replyTo($customerEmail);
        }

        $visibleData = $this->visibleData($wizard, $submission);
        $hasReceiver = false;
        foreach ($wizard->getMailSettings()->getReceivers() as $receiver) {
            $emailAddress = $receiver['email'] ?? null;
            if (! is_string($emailAddress) || ! filter_var($emailAddress, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            if (! $this->meets($receiver['conditions'] ?? null, $visibleData)) {
                continue;
            }

            $address = new Address($emailAddress, (string) ($receiver['name'] ?? ''));
            match ($receiver['receiverType'] ?? 'to') {
                'cc' => $email->addCc($address),
                'bcc' => $email->addBcc($address),
                default => $email->addTo($address),
            };
            $hasReceiver = true;
        }

        if ($hasReceiver) {
            $this->mailer->send($email);
        }
    }

    private function customerEmail(WizardFormInterface $wizard, WizardSubmissionInterface $submission): ?string
    {
        $toFieldKey = $wizard->getMailSettings()->getCustomerEmailToField();
        if (! $toFieldKey) {
            return null;
        }

        $customerEmail = $this->findValueRecursive($this->visibleData($wizard, $submission), $toFieldKey);

        return \is_string($customerEmail) && filter_var($customerEmail, \FILTER_VALIDATE_EMAIL) ? $customerEmail : null;
    }

    /**
     * The customer address is typed in by the visitor, so the form must not become a way to flood someone's inbox.
     */
    private function mayMailCustomer(WizardFormInterface $wizard, WizardSubmissionInterface $submission): bool
    {
        $address = $this->customerEmail($wizard, $submission);
        if ($address === null || $this->limiter === null || $this->limiter->attempt('customer_mail', mb_strtolower($address), $this->maxCustomerMails, $this->interval)) {
            return true;
        }

        $this->logger->warning('Form wizard: customer mail not sent, too many mails to this address.', [
            'submission' => $submission->getUuid(),
        ]);

        return false;
    }

    private function mailCustomer(WizardFormInterface $wizard, WizardSubmissionInterface $submission): bool
    {
        $customerEmail = $this->customerEmail($wizard, $submission);
        if ($customerEmail === null) {
            return false;
        }

        $email = $this->createBaseEmail($wizard, $submission, false);
        if (! $email) {
            return false;
        }

        $email->to($customerEmail);
        $this->mailer->send($email);

        return true;
    }

    /**
     * @param array{subject: string, text: string}|null $statusMail
     */
    private function createBaseEmail(WizardFormInterface $wizard, WizardSubmissionInterface $submission, bool $isAdmin, ?array $statusMail = null): ?TemplatedEmail
    {
        $fromEmail = $wizard->getMailSettings()->getFromEmail() ?: $this->defaultFromEmail;
        if (! filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $submissionData = $this->visibleData($wizard, $submission);
        $displayFields = [];

        foreach ($wizard->getSteps() as $step) {
            $stepData = $submissionData[$step->getUuid()] ?? [];
            if (! is_array($stepData)) {
                continue;
            }

            foreach ($step->getStepFields() as $stepField) {
                $shouldInclude = $isAdmin
                    ? $stepField->isIncludeInAdminMail()
                    : $stepField->isIncludeInCustomerMail();

                if (! $shouldInclude) {
                    continue;
                }

                $field = $stepField->getField();
                $fieldName = $field->getName();

                if (! array_key_exists($fieldName, $stepData)) {
                    continue;
                }

                $mappedValue = $this->fieldValueMapper->map($field, $stepData[$fieldName]);

                $displayFields[] = [
                    'label' => $field->getLabel() ?: $fieldName,
                    'value' => $this->translateValue($mappedValue),
                    'width' => $stepField->getWidth() ?: 12,
                    'files' => $this->fileLinks($field->getType(), $field->getConfig(), $stepData[$fieldName], $submission, $isAdmin),
                ];
            }
        }

        $receipt = $this->priceCalculator->getReceipt($wizard, $submissionData);
        $variables = $this->variables($wizard, $submission, $submissionData, $receipt);
        $lists = $this->lists($wizard, $submissionData);
        $introText = $statusMail['text'] ?? ($isAdmin ? $wizard->getMailSettings()->getMailTextAdmin() : $wizard->getMailSettings()->getMailTextCustomer());
        $subject = $statusMail['subject'] ?? $this->subjectFor($wizard, $isAdmin);

        $attachments = $isAdmin && $statusMail === null ? $this->attachments($wizard, $submission, $submissionData) : [];
        $branding = $this->branding->resolve($wizard, UrlOrigin::of($submission->getReturnUrl()), $this->translator->getLocale());

        $email = new TemplatedEmail()
            ->from(new Address($fromEmail, $wizard->getMailSettings()->getFromName() ?: $this->defaultFromName))
            ->subject($this->templateRenderer->render($subject, $variables, false, $lists))
            ->htmlTemplate($branding->htmlTemplate)
            ->textTemplate($branding->textTemplate)
            ->context([
                'wizard' => $wizard,
                'branding' => $branding,
                'senderName' => $wizard->getMailSettings()->getFromName() ?: $this->defaultFromName,
                'fields' => $displayFields,
                'introText' => $intro = $this->introText($wizard, $introText, $variables, $lists, $submissionData, $isAdmin || $statusMail !== null),
                'introPlain' => self::plain($intro),
                'showData' => $statusMail === null && ($isAdmin ? $wizard->getMailSettings()->isIncludeFormCopyInAdminMail() : ($wizard->getMailSettings()->isIncludeFormCopyInCustomerMail() || \count($displayFields) > 0)),
                'receipt' => $statusMail === null ? $this->receiptFor($wizard, $receipt, $isAdmin) : ($receipt->isEmpty() ? null : $receipt),
                'currency' => $submission->getCurrency(),
                'reference' => $submission->getUuid(),
                ...$this->providedContext($wizard, $submission, $statusMail !== null),
            ]);

        foreach ($attachments as [$stream, $file]) {
            $email->attach($stream, $file->name, $file->mimeType);
        }

        return $email;
    }

    /**
     * @param array<string, string> $variables
     * @param array<string, list<array<string, string>>> $lists
     * @param array<string, array<string, mixed>> $visibleData
     */
    private function introText(WizardFormInterface $wizard, ?string $mainText, array $variables, array $lists, array $visibleData, bool $mainTextOnly): string
    {
        $parts = [$this->templateRenderer->render($mainText, $variables, true, $lists)];
        if (! $mainTextOnly) {
            foreach ($wizard->getMailSettings()->getCustomerTextBlocks() as $block) {
                if ($this->meets($block['conditions'] ?? null, $visibleData)) {
                    $parts[] = $this->templateRenderer->render($block['text'], $variables, true, $lists);
                }
            }
        }

        return implode("\n", array_filter($parts, static fn (string $part): bool => trim($part) !== ''));
    }

    /**
     * A stored rule that can no longer be read never matches, so nothing is sent or shown by accident.
     *
     * @param array<string, mixed>|null $conditions
     * @param array<string, array<string, mixed>> $visibleData
     */
    private function meets(?array $conditions, array $visibleData): bool
    {
        if ($conditions === null || ($conditions['rules'] ?? []) === []) {
            return true;
        }

        try {
            return $this->conditionEvaluator->isSatisfied(ConditionSet::fromArray($conditions), $visibleData);
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    /**
     * Admin mails link to the admin download; the customer only sees the file names.
     *
     * @param array<string, mixed> $config
     * @return list<array{name: string, url: string|null}>|null
     */
    private function fileLinks(string $type, array $config, mixed $value, WizardSubmissionInterface $submission, bool $isAdmin): ?array
    {
        if ($type !== 'file_upload') {
            return null;
        }

        $origin = UrlOrigin::of($submission->getReturnUrl());

        return array_map(fn (FileReference $file): array => [
            'name' => $file->name,
            'url' => $isAdmin && FileUploadAdminMail::fromConfig($config) !== FileUploadAdminMail::Attachment ? $this->downloads?->generate($submission->getUuid(), $file->id, $origin) : null,
        ], FileReference::listFrom($value));
    }

    /**
     * @param array<string, array<string, mixed>> $visibleData
     * @return list<array{resource, FileReference}>
     */
    private function attachments(WizardFormInterface $wizard, WizardSubmissionInterface $submission, array $visibleData): array
    {
        if ($this->files === null) {
            return [];
        }

        $attachments = [];
        foreach ($wizard->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if ($field->getType() !== CoreFieldType::FILE_UPLOAD || FileUploadAdminMail::fromConfig($field->getConfig()) !== FileUploadAdminMail::Attachment) {
                    continue;
                }

                foreach (FileReference::listFrom($visibleData[$step->getUuid()][$field->getName()] ?? null) as $file) {
                    $stream = $this->files->readStream($submission->getUuid(), $file->id);
                    if (\is_resource($stream)) {
                        $attachments[] = [$stream, $file];
                    }
                }
            }
        }

        return $attachments;
    }

    private static function plain(string $html): string
    {
        $text = preg_replace(['#<br\s*/?>#i', '#</(p|div|li|h[1-6])>#i'], ["\n", "\n\n"], $html) ?? $html;
        $text = html_entity_decode(strip_tags($text), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }

    private function subjectFor(WizardFormInterface $wizard, bool $isAdmin): string
    {
        $customerSubject = $isAdmin ? null : $wizard->getMailSettings()->getCustomerSubject();

        return ($customerSubject ?: $wizard->getMailSettings()->getSubject()) ?: $wizard->getTitle();
    }

    private function receiptFor(WizardFormInterface $wizard, WizardReceiptInterface $receipt, bool $isAdmin): ?WizardReceiptInterface
    {
        $enabled = $isAdmin ? $wizard->getMailSettings()->isIncludeReceiptInAdminMail() : $wizard->getMailSettings()->isIncludeReceiptInCustomerMail();

        return $enabled && ! $receipt->isEmpty() ? $receipt : null;
    }

    /**
     * Field variables use the field name; general variables also have Dutch aliases.
     *
     * @param array<string, array<string, mixed>> $visibleData
     * @return array<string, string>
     */
    private function variables(WizardFormInterface $wizard, WizardSubmissionInterface $submission, array $visibleData, WizardReceiptInterface $receipt): array
    {
        $variables = [];
        foreach ($wizard->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $stepData = $visibleData[$step->getUuid()] ?? [];
                if (! \is_array($stepData) || ! \array_key_exists($field->getName(), $stepData) || isset($variables[$field->getName()])) {
                    continue;
                }

                if ($field->getType() === self::REPEATABLE_GROUP) {
                    $variables = [...$variables, ...$this->groupVariables($field->getName(), $this->rows($field->getConfig(), $stepData[$field->getName()]))];
                    continue;
                }

                $variables[$field->getName()] = $this->stringify($this->translateValue($this->fieldValueMapper->map($field, $stepData[$field->getName()])));
            }
        }

        $currency = $submission->getCurrency();
        $general = [
            'reference' => $submission->getUuid(),
            'date' => $submission->getCreatedAt()->format('d-m-Y'),
            'total' => ! $this->commerce->isEnabled() ? '' : sprintf('%s %s', $currency === 'EUR' ? '€' : $currency, number_format($receipt->getTotalCents() / 100, 2, ',', '.')),
            'form' => $wizard->getTitle(),
        ];
        $aliases = [
            'referentie' => 'reference',
            'datum' => 'date',
            'totaal' => 'total',
            'formulier' => 'form',
        ];
        foreach ($aliases as $alias => $name) {
            $general[$alias] = $general[$name];
        }

        foreach ($this->contextProviders as $provider) {
            $general = [...$general, ...$provider->variables($wizard, $submission)];
        }

        return [...$variables, ...$general];
    }

    /**
     * @return array<string, mixed>
     */
    private function providedContext(WizardFormInterface $wizard, WizardSubmissionInterface $submission, bool $statusMail): array
    {
        $context = [];
        foreach ($this->contextProviders as $provider) {
            $context = [...$context, ...$provider->context($wizard, $submission, $statusMail)];
        }

        return $context;
    }

    /**
     * Rows of every repeatable group, for {{#group}} … {{/group}} blocks.
     *
     * @param array<string, array<string, mixed>> $visibleData
     * @return array<string, list<array<string, string>>>
     */
    private function lists(WizardFormInterface $wizard, array $visibleData): array
    {
        $lists = [];
        foreach ($wizard->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if ($field->getType() === self::REPEATABLE_GROUP && ! isset($lists[$field->getName()])) {
                    $lists[$field->getName()] = $this->rows($field->getConfig(), $visibleData[$step->getUuid()][$field->getName()] ?? []);
                }
            }
        }

        return $lists;
    }

    /**
     * @param array<string, mixed> $config
     * @return list<array<string, string>> per row: "nr" and every row field name => display text
     */
    private function rows(array $config, mixed $value): array
    {
        $rowFields = array_values(array_filter(
            \is_array($config['rowFields'] ?? null) ? $config['rowFields'] : [],
            static fn (mixed $rowField): bool => \is_array($rowField) && \is_string($rowField['name'] ?? null),
        ));
        $rows = [];
        foreach (\is_array($value) ? array_values($value) : [] as $index => $entry) {
            $row = [
                'nr' => (string) ($index + 1),
            ];
            foreach ($rowFields as $rowField) {
                $options = \is_array($rowField['options'] ?? null) ? $rowField['options'] : [];
                $row[$rowField['name']] = $this->stringify($this->translateValue(
                    $this->fieldValueMapper->mapFromConfig(\is_array($entry) ? ($entry[$rowField['name']] ?? null) : null, $rowField, $options),
                ));
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * {{group}} = one line per row, {{group.count}} = number of rows, {{group.field}} = that field of all rows.
     *
     * @param list<array<string, string>> $rows
     * @return array<string, string>
     */
    private function groupVariables(string $name, array $rows): array
    {
        $lines = array_map(static function (array $row): string {
            $nr = $row['nr'];
            unset($row['nr']);

            return $nr . '. ' . implode(', ', array_filter($row, static fn (string $part): bool => trim($part) !== ''));
        }, $rows);
        $variables = [
            $name => implode("\n", $lines),
            $name . '.count' => (string) \count($rows),
        ];
        foreach (array_keys($rows[0] ?? []) as $rowField) {
            if ($rowField !== 'nr') {
                $variables[$name . '.' . $rowField] = implode(', ', array_filter(array_column($rows, $rowField), static fn (string $part): bool => trim($part) !== ''));
            }
        }

        return $variables;
    }

    private function stringify(mixed $value): string
    {
        return match (true) {
            \is_array($value) && \array_key_exists('value', $value) => $this->stringify($value['value']),
            \is_array($value) => implode(', ', array_filter(array_map($this->stringify(...), $value), static fn (string $part): bool => $part !== '')),
            \is_bool($value) => $value ? $this->trans('email.yes') : $this->trans('email.no'),
            \is_scalar($value) => (string) $value,
            $value instanceof \DateTimeInterface => $value->format('d-m-Y'),
            default => '',
        };
    }

    private function translateValue(mixed $value): mixed
    {
        if ($value instanceof TranslatableInterface) {
            return $value->trans($this->translator);
        }

        if (is_array($value)) {
            return array_map(function ($v) {
                if (is_array($v) && array_key_exists('value', $v)) {
                    $v['value'] = $this->translateValue($v['value']);
                    return $v;
                }

                return $this->translateValue($v);
            }, $value);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function findValueRecursive(array $data, string $targetKey): ?string
    {
        foreach ($data as $key => $value) {
            if ($key === $targetKey && is_string($value)) {
                return $value;
            }
            if (is_array($value)) {
                $result = $this->findValueRecursive($value, $targetKey);
                if ($result) {
                    return $result;
                }
            }
        }
        return null;
    }

    private function trans(string $id): string
    {
        return $this->translator->trans(
            self::TRANSLATION_DOMAIN . '.' . $id,
            [],
            self::TRANSLATION_DOMAIN
        );
    }
}
