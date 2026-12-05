<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

/**
 * One typed block of the inbox pane. Every text and amount is final, so the pane only renders.
 *
 * @phpstan-type MoneyLine array{label: string, quantity: int, unitPrice: ?string, amount: string, refunded?: ?string}
 * @phpstan-type Amount array{label: string, amount: string}
 * @phpstan-type Money array{
 *     status: ?string,
 *     lines: list<MoneyLine>,
 *     discounts: list<Amount>,
 *     subtotal: ?string,
 *     vat: list<Amount>,
 *     total: string,
 *     note: ?string,
 *     method: ?string,
 *     refunded?: ?string,
 *     refundHint?: ?string,
 * }
 *
 * @internal
 */
final readonly class SubmissionDetailSection
{
    /**
     * @param array<string, mixed> $content
     * @param list<SectionAction>  $actions
     */
    private function __construct(
        public SubmissionDetailSectionType $type,
        private array $content,
        public array $actions = [],
    ) {
    }

    public function withActions(SectionAction ...$actions): self
    {
        return new self($this->type, $this->content, [...$this->actions, ...array_values($actions)]);
    }

    /**
     * @param list<array{title: string, answers: list<array{label: string, value: string}>}> $steps
     */
    public static function answers(array $steps): self
    {
        return new self(SubmissionDetailSectionType::Answers, [
            'steps' => $steps,
        ]);
    }

    /**
     * @param Money $money
     */
    public static function money(array $money): self
    {
        return new self(SubmissionDetailSectionType::Money, $money);
    }

    /**
     * @param list<array{label: string, href?: string}> $items `href` is an admin download path
     */
    public static function documents(array $items): self
    {
        return new self(SubmissionDetailSectionType::Documents, [
            'items' => $items,
        ]);
    }

    /**
     * @param list<array{label: string, at: string}> $events
     */
    public static function history(array $events): self
    {
        return new self(SubmissionDetailSectionType::History, [
            'events' => $events,
        ]);
    }

    public static function notice(NoticeTone $tone, string $text): self
    {
        return new self(SubmissionDetailSectionType::Notice, [
            'tone' => $tone->value,
            'text' => $text,
        ]);
    }

    /**
     * @param \Closure(SectionAction): string $endpoint the admin path an action posts to
     *
     * @return array<string, mixed>
     */
    public function toArray(?\Closure $endpoint = null): array
    {
        return [
            'type' => $this->type->value,
            ...$this->content,
            'actions' => $endpoint === null ? [] : array_map(static fn (SectionAction $action): array => [
                'key' => $action->key,
                'label' => $action->label,
                'tone' => $action->tone->value,
                'endpoint' => $endpoint($action),
                'dialog' => $action->dialog,
            ], $this->actions),
        ];
    }
}
