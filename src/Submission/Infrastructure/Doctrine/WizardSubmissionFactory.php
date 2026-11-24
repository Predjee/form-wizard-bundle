<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine;

use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionFactoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @internal Factory responsible for building submission entities.
 */
class WizardSubmissionFactory implements WizardSubmissionFactoryInterface
{
    public function createNew(): WizardSubmissionInterface
    {
        return new WizardSubmission();
    }
}
