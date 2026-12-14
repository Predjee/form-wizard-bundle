<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Twig;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Framework-agnostic styling of the form templates. Every element renders a stable `hive-*` hook class
 * (used by the optional bundle stylesheet and the JavaScript) followed by the classes the host configures
 * under `yiggle_hive.theme.classes`, e.g. Tailwind utilities or Bootstrap classes:
 *
 *     yiggle_hive:
 *         theme:
 *             classes:
 *                 button_primary: 'btn btn-primary'
 *
 * Templates call `hive_class('button_primary')`; unknown elements only return the configured classes.
 *
 * @internal
 */
final class ThemeExtension extends AbstractExtension
{
    /**
     * Element => hook classes. These names are part of the documented markup contract.
     */
    public const array HOOKS = [
        'shell' => 'hive-shell',
        'card' => 'hive-card',
        'inline' => 'hive-inline',
        'header' => 'hive-header',
        'progress' => 'hive-progress',
        'progress_bar' => 'hive-progress-track',
        'progress_segment' => 'hive-progress-segment',
        'progress_segment_done' => 'hive-progress-segment is-done',
        'progress_label' => 'hive-progress-meta',
        'stepper' => 'hive-stepper',
        'step' => 'hive-stepper-item',
        'step_current' => 'hive-stepper-item is-current',
        'step_done' => 'hive-stepper-item is-done',
        'step_marker' => 'hive-stepper-dot',
        'step_label' => 'hive-stepper-label',
        'layout' => 'hive-layout',
        'layout_with_receipt' => 'hive-layout hive-has-receipt',
        'main' => 'hive-main',
        'title' => 'hive-title',
        'lead' => 'hive-lead',
        'fields' => 'hive-field-grid',
        'field' => 'hive-field',
        'fieldset' => 'hive-field hive-fieldset',
        'label' => 'hive-label',
        'legend' => 'hive-label hive-legend',
        'required' => 'hive-required',
        'control' => 'hive-control',
        'input' => 'hive-input',
        'select' => 'hive-input hive-select',
        'textarea' => 'hive-input hive-textarea',
        'help' => 'hive-help',
        'errors' => 'hive-errors',
        'error' => 'hive-error',
        'error_summary' => 'hive-error-summary',
        'error_summary_title' => 'hive-error-summary-title',
        'error_summary_list' => 'hive-error-summary-list',
        'error_summary_item' => 'hive-error-summary-item',
        'choices' => 'hive-selection-cards-container',
        'choice' => 'hive-selection-card',
        'choice_input' => 'hive-selection-input',
        'choice_label' => 'hive-selection-label',
        'actions' => 'hive-actions',
        'captcha' => 'hive-captcha',
        'receipt_vat' => 'hive-receipt-vat',
        'actions_start' => 'hive-actions-left',
        'actions_end' => 'hive-actions-right',
        'button_primary' => 'hive-btn hive-btn-primary',
        'button_secondary' => 'hive-btn hive-btn-secondary',
        'button_link' => 'hive-btn-link-muted',
        'reset' => 'hive-reset-wrapper',
        'repeatable' => 'hive-repeatable-field',
        'repeatable_group' => 'hive-repeatable-group',
        'repeatable_rows' => 'hive-repeatable-container',
        'repeatable_row' => 'hive-repeatable-row',
        'repeatable_row_head' => 'hive-repeatable-row-head',
        'repeatable_row_title' => 'hive-repeatable-row-title',
        'repeatable_actions' => 'hive-repeatable-actions',
        'button_add' => 'hive-btn-add',
        'button_remove' => 'hive-btn hive-btn-link hive-btn-remove',
        'upload' => 'hive-file-upload',
        'file_list' => 'hive-file-list',
        'file_name' => 'hive-file-name',
        'file_size' => 'hive-file-size',
        'file_remove' => 'hive-file-remove',
        'file_limit' => 'hive-file-limit',
        'content_block' => 'hive-content-block',
        'content_block_title' => 'hive-content-block-title',
        'content_block_image' => 'hive-content-block-image',
        'content_block_text' => 'hive-content-block-text',
        'aside' => 'hive-aside',
        'aside_card' => 'hive-aside-card',
        'receipt' => 'hive-receipt',
        'receipt_title' => 'hive-receipt-title',
        'receipt_empty' => 'hive-receipt-empty',
        'receipt_group' => 'hive-receipt-group',
        'receipt_group_title' => 'hive-receipt-group-title',
        'receipt_item_title' => 'hive-receipt-group-item-title',
        'receipt_lines' => 'hive-receipt-lines',
        'receipt_line' => 'hive-receipt-line',
        'receipt_line_description' => 'hive-receipt-line-description',
        'receipt_total' => 'hive-receipt-total',
        'receipt_total_value' => 'hive-receipt-total-value',
        'receipt_tax_included' => 'hive-receipt-tax-included',
        'order_summary' => 'hive-order-summary',
        'order_summary_notices' => 'hive-order-summary-notices',
        'order_summary_notice' => 'hive-order-summary-notice',
        'order_summary_notice_blocking' => 'hive-order-summary-notice hive-order-summary-notice-blocking',
        'order_summary_discount' => 'hive-order-summary-discount',
        'order_summary_note' => 'hive-order-summary-note',
        'receipt_mobile' => 'hive-receipt-mobile',
        'receipt_mobile_summary' => 'hive-mobile-header',
        'receipt_mobile_body' => 'hive-mobile-body',
        'status' => 'hive-success',
        'status_card' => 'hive-success-card',
        'status_title' => 'hive-success-title',
        'status_text' => 'hive-success-text',
        'status_actions' => 'hive-success-actions',
        'summary' => 'hive-success-summary',
        'summary_body' => 'hive-summary-body',
        'summary_section' => 'hive-summary-section',
        'summary_title' => 'hive-summary-group-title',
        'summary_list' => 'hive-summary-list',
        'summary_row' => 'hive-summary-row',
        'summary_item' => 'hive-summary-item',
        'summary_item_title' => 'hive-summary-item-label',
        'summary_item_details' => 'hive-summary-item-details',
        'summary_badge' => 'hive-summary-badge',
        'summary_price' => 'hive-summary-price',
        'answers' => 'hive-answers',
        'answers_step' => 'hive-answers-step',
        'answers_step_title' => 'hive-answers-step-title',
        'answers_list' => 'hive-answers-list',
        'answers_row' => 'hive-answers-row',
        'answers_entries' => 'hive-answers-entries',
        'answers_entry' => 'hive-answers-entry',
        'page' => 'hive-page',
        'leave' => 'hive-leave',
        'page_card' => 'hive-page-card',
        'page_title' => 'hive-page-title',
        'page_amount' => 'hive-page-amount',
        'alert_error' => 'hive-alert hive-alert-error',
        'preview_banner' => 'hive-preview-banner',
    ];

    /**
     * @param array<string, string> $classes element => extra classes
     */
    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        #[Autowire(param: 'yiggle_hive.theme.classes')]
        private readonly array $classes = [],
        #[Autowire(param: 'yiggle_hive.theme.heading_level')]
        private readonly int $headingLevel = 2,
        #[Autowire(param: 'yiggle_hive.theme.page_template')]
        private readonly ?string $pageTemplate = null,
    ) {
    }

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('hive_class', $this->classFor(...)),
            new TwigFunction('hive_width_class', $this->widthClass(...)),
            new TwigFunction('hive_heading', fn (int $offset = 0): string => 'h' . min(6, max(1, $this->headingLevel + $offset))),
            new TwigFunction('hive_page_template', fn (): ?string => $this->pageTemplate),
            new TwigFunction('hive_form_attributes', $this->formAttributes(...)),
        ];
    }

    /**
     * Stimulus wiring of the form <form>; merge it into form_start(form, { attr: … }) in custom variants. Pass
     * `receipt` as `hive_shows_receipt(hiveForm)`: the live receipt is wired only where the form shows one.
     *
     * @param array<string, string> $attr
     * @return array<string, string>
     */
    public function formAttributes(string $formId, array $attr = [], bool $receipt = false): array
    {
        $condition = 'yiggle--hive-bundle--condition';
        $controllers = ['yiggle--hive-bundle--field-validation', $condition];
        $actions = [\sprintf('input->%1$s#refresh change->%1$s#refresh', $condition)];
        $wiring = [];
        if ($receipt) {
            $trigger = 'yiggle--hive-bundle--receipt-trigger';
            array_unshift($controllers, $trigger);
            $actions[] = \sprintf('%2$s:change->%1$s#update hive-repeatable:change->%1$s#update', $trigger, $condition);
            $wiring = [
                'data-' . $trigger . '-url-value' => $this->urls->generate('hive_receipt_preview', [
                    'id' => $formId,
                ]),
                'data-' . $trigger . '-target' => 'form',
            ];
        }

        return [
            ...$attr,
            'data-controller' => trim(implode(' ', $controllers) . ' ' . ($attr['data-controller'] ?? '')),
            ...$wiring,
            'data-action' => trim(implode(' ', $actions) . ' ' . ($attr['data-action'] ?? '')),
        ];
    }

    public function classFor(string $element, string $extra = ''): string
    {
        return trim(implode(' ', array_filter([self::HOOKS[$element] ?? '', $this->classes[$element] ?? '', $extra], static fn (string $part): bool => $part !== '')));
    }

    /**
     * Column width (1–12) of a field in the 12-column field grid: hook `hive-col-N` plus `classes.width_N`.
     */
    public function widthClass(mixed $width): string
    {
        $columns = is_numeric($width) ? max(1, min(12, (int) $width)) : 12;

        return trim('hive-col-' . $columns . ' ' . ($this->classes['width_' . $columns] ?? ''));
    }
}
