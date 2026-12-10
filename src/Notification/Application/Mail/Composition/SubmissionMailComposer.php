<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Composition;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\Hive\Form\Application\Locale\FormLocale;
use Yiggle\Hive\Form\Application\Mail\MailTemplateRegistry;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Notification\Application\Mail\Branding\MailBrandingResolver;
use Yiggle\Hive\Notification\Application\Mail\Port\MailContextProviderInterface;
use Yiggle\Hive\Notification\Application\Mail\Template\MailTemplateRenderer;
use Yiggle\Hive\Notification\Application\Mail\Template\MailVariableBuilder;
use Yiggle\Hive\Submission\Application\Receipt\SubmissionReceipts;
use Yiggle\Hive\Submission\Application\Security\UrlOrigin;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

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
        private MailSender $sender,
        private MailAnswers $answers,
        private MailTemplateRenderer $templateRenderer = new MailTemplateRenderer(),
        private MailBrandingResolver $branding = new MailBrandingResolver(new MailTemplateRegistry()),
        #[AutowireIterator(MailContextProviderInterface::TAG)]
        private iterable $contextProviders = [],
    ) {
    }

    /**
     * @param array{subject: string, text: string}|null $statusMail replaces subject and intro of a status mail
     * @return ComposedMail|null null when there is no valid sender address
     */
    public function compose(FormInterface $wizard, SubmissionInterface $submission, bool $isAdmin, ?array $statusMail = null): ?ComposedMail
    {
        // The questions the person answered, also when the form changed since; settings stay the form's own.
        $wizard = $submission->answeredForm($wizard);
        $sender = $this->sender->of($wizard);
        if ($sender === null) {
            return null;
        }

        $settings = $wizard->getMailSettings();
        $fromEmail = $sender['email'];
        $fromName = $sender['name'];
        $submissionData = $this->conditions->visibleData($wizard, $submission);
        $displayFields = $this->answers->fields($wizard, $submission, $submissionData, $isAdmin);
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
            attachments: $isAdmin && $statusMail === null ? $this->answers->attachments($wizard, $submissionData) : [],
        );
    }

    /**
     * @param array<string, string> $variables
     * @param array<string, list<array<string, string>>> $lists
     * @param array<string, array<string, mixed>> $visibleData
     */
    private function introText(FormInterface $wizard, ?string $mainText, array $variables, array $lists, array $visibleData, bool $mainTextOnly): string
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
     * @return array<string, mixed>
     */
    private function providedContext(FormInterface $wizard, SubmissionInterface $submission, bool $statusMail): array
    {
        $context = [];
        foreach ($this->contextProviders as $provider) {
            $context = [...$context, ...$provider->context($wizard, $submission, $statusMail)];
        }

        return $context;
    }

    private function subjectFor(FormInterface $wizard, bool $isAdmin): string
    {
        $customerSubject = $isAdmin ? null : $wizard->getMailSettings()->getCustomerSubject();

        return ($customerSubject ?: $wizard->getMailSettings()->getSubject()) ?: $wizard->getTitle();
    }

    private function receiptFor(FormInterface $wizard, ReceiptInterface $receipt, bool $isAdmin): ?ReceiptInterface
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
