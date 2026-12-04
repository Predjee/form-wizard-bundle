<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Repository;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Orders of placed submissions, one per submission at most.
 *
 * @api
 * @use-only
 */
interface OrderRepositoryInterface
{
    /**
     * Persists a new order with its lines; the caller flushes (saving the submission flushes it too).
     */
    public function add(Order $order): void;

    public function findBySubmission(WizardSubmissionInterface $submission): ?Order;

    public function countByForm(string $formUuid): int;
}
