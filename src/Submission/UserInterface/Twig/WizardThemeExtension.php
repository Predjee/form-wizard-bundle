<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Twig;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Framework-agnostic styling of the wizard templates. Every element renders a stable `yw-*` hook class
 * (used by the optional bundle stylesheet and the JavaScript) followed by the classes the host configures
 * under `yiggle_form_wizard.theme.classes`, e.g. Tailwind utilities or Bootstrap classes:
 *
 *     yiggle_form_wizard:
 *         theme:
 *             classes:
 *                 button_primary: 'btn btn-primary'
 *
 * Templates call `yw_class('button_primary')`; unknown elements only return the configured classes.
 *
 * @internal
 */
final class WizardThemeExtension extends AbstractExtension
{
    /**
     * Element => hook classes. These names are part of the documented markup contract.
     */
    public const array HOOKS = [
        'shell' => 'yw-shell',
        'card' => 'yw-card',
        'inline' => 'yw-inline',
        'header' => 'yw-header',
        'progress' => 'yw-progress',
        'progress_bar' => 'yw-progress-track',
        'progress_segment' => 'yw-progress-segment',
        'progress_segment_done' => 'yw-progress-segment is-done',
        'progress_label' => 'yw-progress-meta',
        'stepper' => 'yw-stepper',
        'step' => 'yw-stepper-item',
        'step_current' => 'yw-stepper-item is-current',
        'step_done' => 'yw-stepper-item is-done',
        'step_marker' => 'yw-stepper-dot',
        'step_label' => 'yw-stepper-label',
        'layout' => 'yw-layout',
        'layout_with_receipt' => 'yw-layout yw-has-receipt',
        'main' => 'yw-main',
        'title' => 'yw-title',
        'lead' => 'yw-lead',
        'fields' => 'yw-field-grid',
        'field' => 'yw-field',
        'fieldset' => 'yw-field yw-fieldset',
        'label' => 'yw-label',
        'legend' => 'yw-label yw-legend',
        'required' => 'yw-required',
        'control' => 'yw-control',
        'input' => 'yw-input',
        'select' => 'yw-input yw-select',
        'textarea' => 'yw-input yw-textarea',
        'help' => 'yw-help',
        'errors' => 'yw-errors',
        'error' => 'yw-error',
        'error_summary' => 'yw-error-summary',
        'error_summary_title' => 'yw-error-summary-title',
        'error_summary_list' => 'yw-error-summary-list',
        'error_summary_item' => 'yw-error-summary-item',
        'choices' => 'yw-selection-cards-container',
        'choice' => 'yw-selection-card',
        'choice_input' => 'yw-selection-input',
        'choice_label' => 'yw-selection-label',
        'actions' => 'yw-actions',
        'captcha' => 'yw-captcha',
        'receipt_vat' => 'yw-receipt-vat',
        'actions_start' => 'yw-actions-left',
        'actions_end' => 'yw-actions-right',
        'button_primary' => 'yw-btn yw-btn-primary',
        'button_secondary' => 'yw-btn yw-btn-secondary',
        'button_link' => 'yw-btn-link-muted',
        'reset' => 'yw-reset-wrapper',
        'repeatable' => 'yw-repeatable-field',
        'repeatable_group' => 'yw-repeatable-group',
        'repeatable_rows' => 'yw-repeatable-container',
        'repeatable_row' => 'yw-repeatable-row',
        'repeatable_row_head' => 'yw-repeatable-row-head',
        'repeatable_row_title' => 'yw-repeatable-row-title',
        'repeatable_actions' => 'yw-repeatable-actions',
        'button_add' => 'yw-btn-add',
        'button_remove' => 'yw-btn yw-btn-link yw-btn-remove',
        'upload' => 'yw-file-upload',
        'file_list' => 'yw-file-list',
        'file_name' => 'yw-file-name',
        'file_size' => 'yw-file-size',
        'file_remove' => 'yw-file-remove',
        'file_limit' => 'yw-file-limit',
        'content_block' => 'yw-content-block',
        'content_block_title' => 'yw-content-block-title',
        'content_block_image' => 'yw-content-block-image',
        'content_block_text' => 'yw-content-block-text',
        'aside' => 'yw-aside',
        'aside_card' => 'yw-aside-card',
        'receipt' => 'yw-receipt',
        'receipt_title' => 'yw-receipt-title',
        'receipt_empty' => 'yw-receipt-empty',
        'receipt_group' => 'yw-receipt-group',
        'receipt_group_title' => 'yw-receipt-group-title',
        'receipt_item_title' => 'yw-receipt-group-item-title',
        'receipt_lines' => 'yw-receipt-lines',
        'receipt_line' => 'yw-receipt-line',
        'receipt_line_description' => 'yw-receipt-line-description',
        'receipt_total' => 'yw-receipt-total',
        'receipt_total_value' => 'yw-receipt-total-value',
        'order_summary' => 'yw-order-summary',
        'order_summary_notices' => 'yw-order-summary-notices',
        'order_summary_notice' => 'yw-order-summary-notice',
        'order_summary_notice_blocking' => 'yw-order-summary-notice yw-order-summary-notice-blocking',
        'order_summary_discount' => 'yw-order-summary-discount',
        'order_summary_note' => 'yw-order-summary-note',
        'receipt_mobile' => 'yw-receipt-mobile',
        'receipt_mobile_summary' => 'yw-mobile-header',
        'receipt_mobile_body' => 'yw-mobile-body',
        'status' => 'yw-success',
        'status_card' => 'yw-success-card',
        'status_title' => 'yw-success-title',
        'status_text' => 'yw-success-text',
        'status_actions' => 'yw-success-actions',
        'summary' => 'yw-success-summary',
        'summary_body' => 'yw-summary-body',
        'summary_section' => 'yw-summary-section',
        'summary_title' => 'yw-summary-group-title',
        'summary_list' => 'yw-summary-list',
        'summary_row' => 'yw-summary-row',
        'summary_item' => 'yw-summary-item',
        'summary_item_title' => 'yw-summary-item-label',
        'summary_item_details' => 'yw-summary-item-details',
        'summary_badge' => 'yw-summary-badge',
        'summary_price' => 'yw-summary-price',
        'page' => 'yw-page',
        'page_card' => 'yw-page-card',
        'page_title' => 'yw-page-title',
        'page_amount' => 'yw-page-amount',
        'alert_error' => 'yw-alert yw-alert-error',
        'preview_banner' => 'yw-preview-banner',
    ];

    /**
     * @param array<string, string> $classes element => extra classes
     */
    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        #[Autowire(param: 'yiggle_form_wizard.theme.classes')]
        private readonly array $classes = [],
        #[Autowire(param: 'yiggle_form_wizard.theme.heading_level')]
        private readonly int $headingLevel = 2,
        #[Autowire(param: 'yiggle_form_wizard.theme.page_template')]
        private readonly ?string $pageTemplate = null,
    ) {
    }

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('yw_class', $this->classFor(...)),
            new TwigFunction('yw_width_class', $this->widthClass(...)),
            new TwigFunction('yw_heading', fn (int $offset = 0): string => 'h' . min(6, max(1, $this->headingLevel + $offset))),
            new TwigFunction('yw_page_template', fn (): ?string => $this->pageTemplate),
            new TwigFunction('yw_form_attributes', $this->formAttributes(...)),
        ];
    }

    /**
     * Stimulus wiring of the wizard <form>; merge it into form_start(form, { attr: … }) in custom variants.
     *
     * @param array<string, string> $attr
     * @return array<string, string>
     */
    public function formAttributes(string $wizardId, array $attr = []): array
    {
        $receipt = 'yiggle--form-wizard-bundle--receipt-trigger';
        $condition = 'yiggle--form-wizard-bundle--condition';

        return [
            ...$attr,
            'data-controller' => trim($receipt . ' yiggle--form-wizard-bundle--field-validation ' . $condition . ' ' . ($attr['data-controller'] ?? '')),
            'data-' . $receipt . '-url-value' => $this->urls->generate('fw_wizard_preview', [
                'id' => $wizardId,
            ]),
            'data-' . $receipt . '-target' => 'form',
            'data-action' => trim(\sprintf(
                'turbo:submit-end->%1$s#submitEnd input->%2$s#refresh change->%2$s#refresh %2$s:change->%1$s#update %3$s',
                $receipt,
                $condition,
                $attr['data-action'] ?? '',
            )),
        ];
    }

    public function classFor(string $element, string $extra = ''): string
    {
        return trim(implode(' ', array_filter([self::HOOKS[$element] ?? '', $this->classes[$element] ?? '', $extra], static fn (string $part): bool => $part !== '')));
    }

    /**
     * Column width (1–12) of a field in the 12-column field grid: hook `yw-col-N` plus `classes.width_N`.
     */
    public function widthClass(mixed $width): string
    {
        $columns = is_numeric($width) ? max(1, min(12, (int) $width)) : 12;

        return trim('yw-col-' . $columns . ' ' . ($this->classes['width_' . $columns] ?? ''));
    }
}
