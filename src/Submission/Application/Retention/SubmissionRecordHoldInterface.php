<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Retention;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Keeps an expired submission as a record without answers instead of deleting it, for example while the law requires
 * keeping the invoice it belongs to.
 *
 * @api
 */
#[AutoconfigureTag(self::TAG)]
interface SubmissionRecordHoldInterface
{
    public const string TAG = 'yiggle_form_wizard.submission_record_hold';

    public function holds(WizardSubmissionInterface $submission): bool;
}
