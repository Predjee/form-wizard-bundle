<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Completion;

use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Submission\Application\Summary\AnswerSummary;

/**
 * What the thank-you step repeats when the form shows a summary: the answers and, for a form that costs money,
 * the receipt.
 *
 * @internal
 */
final readonly class CompletionSummary
{
    public function __construct(
        public AnswerSummary $answers,
        public ?ReceiptInterface $receipt,
    ) {
    }
}
