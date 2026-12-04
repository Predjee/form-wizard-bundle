<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Receipt;

use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Keeps the receipt a submission was placed with, so what the customer paid never changes with the form (ADR 019).
 * Core stores nothing; Commerce stores an order.
 *
 * @internal
 */
interface StoredReceiptsInterface
{
    /**
     * Called before the new submission is flushed, so both are written together. An empty receipt stores nothing.
     */
    public function store(WizardSubmissionInterface $submission, WizardReceiptInterface $receipt): void;

    /**
     * @return WizardReceiptInterface|null null when nothing was stored for the submission
     */
    public function find(WizardSubmissionInterface $submission): ?WizardReceiptInterface;

    /**
     * How many submissions of the form keep a stored receipt; the builder tells editors a price change leaves them alone.
     */
    public function countForForm(string $formUuid): int;
}
