<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Domain\Model;

/**
 * @api
 * @use-only
 */
interface WizardSubmissionFactoryInterface
{
    public function createNew(): WizardSubmissionInterface;
}
