<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Availability;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Items a stored submission reserves besides those its answers take, such as the lines of its order.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface SubmissionItemsInterface
{
    public const string TAG = 'yiggle_form_wizard.submission_items';

    /**
     * Units by item reference.
     *
     * @return array<string, positive-int>
     */
    public function items(WizardSubmissionInterface $submission): array;
}
