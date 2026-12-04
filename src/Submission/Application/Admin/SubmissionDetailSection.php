<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

/**
 * One typed block of the inbox pane. Every text and amount is final, so the pane only renders.
 *
 * @phpstan-type MoneyLine array{label: string, quantity: int, unitPrice: ?string, amount: string}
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
 * }
 *
 * @internal
 */
final readonly class SubmissionDetailSection
{
    /**
     * @param array<string, mixed> $content
     */
    private function __construct(
        public SubmissionDetailSectionType $type,
        private array $content,
    ) {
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
     * @param list<array{label: string}> $items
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
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            ...$this->content,
        ];
    }
}
