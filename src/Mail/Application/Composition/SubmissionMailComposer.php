<?php

declare(strict_types=1);

namespace Yiggle\Hive\Mail\Application\Composition;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\Hive\Form\Application\Locale\FormLocale;
use Yiggle\Hive\Form\Application\Mail\MailTemplateRegistry;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FileUploadAdminMail;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\Hive\Mail\Application\Branding\MailBrandingResolver;
use Yiggle\Hive\Mail\Application\Port\MailContextProviderInterface;
use Yiggle\Hive\Mail\Application\Template\MailTemplateRenderer;
use Yiggle\Hive\Mail\Application\Template\MailVariableBuilder;
use Yiggle\Hive\Submission\Application\Receipt\SubmissionReceipts;
use Yiggle\Hive\Submission\Application\Security\UrlOrigin;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\Hive\Upload\Application\Download\FileDownloadUrlGeneratorInterface;
use Yiggle\Hive\Upload\Domain\Model\FileReference;

/**
 * Composes the admin, customer and status mail of a submission: sender, subject, branding,
 * field overview, intro text, receipt and the files to attach.
 *
 * @internal
 */
final readonly class SubmissionMailComposer
{
    /**
     * @param iterable<MailContextProviderInterface> $contextProviders
     */
    public function __construct(
        private MailConditions $conditions,
        private MailVariableBuilder $variables,
        private SubmissionReceipts $receipts,
        private FormLocale $locale,
        #[Autowire(param: 'yiggle_hive.notifiers.email.default_from_email')]
        private string $defaultFromEmail,
        #[Autowire(param: 'yiggle_hive.notifiers.email.default_from_name')]
        private string $defaultFromName,
        private MailTemplateRenderer $templateRenderer = new MailTemplateRenderer(),
        private MailBrandingResolver $branding = new MailBrandingResolver(new MailTemplateRegistry()),
        private ?FileDownloadUrlGeneratorInterface $downloads = null,
        #[AutowireIterator(MailContextProviderInterface::TAG)]
        private iterable $contextProviders = [],
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @param array{subject: string, text: string}|null $statusMail replaces subject and intro of a status mail
     * @return ComposedMail|null null when there is no valid sender address
     */
    public function compose(WizardFormInterface $wizard, WizardSubmissionInterface $submission, bool $isAdmin, ?array $statusMail = null): ?ComposedMail
    {
        $settings = $wizard->getMailSettings();
        $fromEmail = $settings->getFromEmail() ?: $this->defaultFromEmail;
        if (! filter_var($fromEmail, \FILTER_VALIDATE_EMAIL)) {
            $this->logger->warning('A mail of form "{form}" is not sent: neither the form nor the bundle has a valid sender address.', [
                'form' => $wizard->getUuid(),
            ]);

            return null;
        }

        $fromName = $settings->getFromName() ?: $this->defaultFromName;
        $submissionData = $this->conditions->visibleData($wizard, $submission);
        $displayFields = $this->displayFields($wizard, $submission, $submissionData, $isAdmin);
        $receipt = $this->receipts->of($submission, $submissionData);
        $variables = $this->variables->variables($wizard, $submission, $submissionData, $receipt);
        $lists = $this->variables->lists($wizard, $submissionData);
        $introText = $statusMail['text'] ?? ($isAdmin ? $settings->getMailTextAdmin() : $settings->getMailTextCustomer());
        $subject = $statusMail['subject'] ?? $this->subjectFor($wizard, $isAdmin);
        $branding = $this->branding->resolve($wizard, UrlOrigin::of($submission->getReturnUrl()), $this->locale->of($wizard));
        $intro = $this->introText($wizard, $introText, $variables, $lists, $submissionData, $isAdmin || $statusMail !== null);

        return new ComposedMail(
            fromEmail: $fromEmail,
            fromName: $fromName,
            subject: $this->templateRenderer->render($subject, $variables, false, $lists),
            htmlTemplate: $branding->htmlTemplate,
            textTemplate: $branding->textTemplate,
            context: [
                'wizard' => $wizard,
                'branding' => $branding,
                'senderName' => $fromName,
                'fields' => $displayFields,
                'introText' => $intro,
                'introPlain' => self::plain($intro),
                'showData' => $statusMail === null && ($isAdmin ? $settings->isIncludeFormCopyInAdminMail() : ($settings->isIncludeFormCopyInCustomerMail() || \count($displayFields) > 0)),
                'receipt' => $statusMail === null ? $this->receiptFor($wizard, $receipt, $isAdmin) : ($receipt->isEmpty() ? null : $receipt),
                'currency' => $submission->getCurrency(),
                'reference' => $submission->getUuid(),
                ...$this->providedContext($wizard, $submission, $statusMail !== null),
            ],
            attachments: $isAdmin && $statusMail === null ? $this->attachments($wizard, $submissionData) : [],
        );
    }

    /**
     * @param array<string, array<string, mixed>> $visibleData
     * @return list<array{label: string, value: mixed, width: int, files: list<array{name: string, url: string|null}>|null}>
     */
    private function displayFields(WizardFormInterface $wizard, WizardSubmissionInterface $submission, array $visibleData, bool $isAdmin): array
    {
        $displayFields = [];
        foreach ($wizard->getSteps() as $step) {
            $stepData = $visibleData[$step->getUuid()] ?? [];
            if (! \is_array($stepData)) {
                continue;
            }

            foreach ($step->getStepFields() as $stepField) {
                if (! ($isAdmin ? $stepField->isIncludeInAdminMail() : $stepField->isIncludeInCustomerMail())) {
                    continue;
                }

                $field = $stepField->getField();
                $fieldName = $field->getName();
                if (! \array_key_exists($fieldName, $stepData)) {
                    continue;
                }

                $displayFields[] = [
                    'label' => $field->getLabel() ?: $fieldName,
                    'value' => $this->variables->displayValue($field, $stepData[$fieldName]),
                    'width' => $stepField->getWidth() ?: 12,
                    'files' => $this->fileLinks($field->getType(), $field->getConfig(), $stepData[$fieldName], $submission, $isAdmin),
                ];
            }
        }

        return $displayFields;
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
                if ($this->conditions->meets($block['conditions'] ?? null, $visibleData)) {
                    $parts[] = $this->templateRenderer->render($block['text'], $variables, true, $lists);
                }
            }
        }

        return implode("\n", array_filter($parts, static fn (string $part): bool => trim($part) !== ''));
    }

    /**
     * Admins get a download link per uploaded file; the customer only sees the file names.
     *
     * @param array<string, mixed> $config
     * @return list<array{name: string, url: string|null}>|null
     */
    private function fileLinks(string $type, array $config, mixed $value, WizardSubmissionInterface $submission, bool $isAdmin): ?array
    {
        if ($type !== CoreFieldType::FILE_UPLOAD) {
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
     * @return list<FileReference>
     */
    private function attachments(WizardFormInterface $wizard, array $visibleData): array
    {
        $attachments = [];
        foreach ($wizard->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if ($field->getType() !== CoreFieldType::FILE_UPLOAD || FileUploadAdminMail::fromConfig($field->getConfig()) !== FileUploadAdminMail::Attachment) {
                    continue;
                }

                foreach (FileReference::listFrom($visibleData[$step->getUuid()][$field->getName()] ?? null) as $file) {
                    $attachments[] = $file;
                }
            }
        }

        return $attachments;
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

    private static function plain(string $html): string
    {
        $text = preg_replace(['#<br\s*/?>#i', '#</(p|div|li|h[1-6])>#i'], ["\n", "\n\n"], $html) ?? $html;
        $text = html_entity_decode(strip_tags($text), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }
}
