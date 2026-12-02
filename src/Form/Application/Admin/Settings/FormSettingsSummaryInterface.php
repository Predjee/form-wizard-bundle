<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Settings;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * Optional next to FormSettingsSectionInterface: the sentence a collapsed section and the form overview show about
 * its state (ADR 017). Plain words for an editor, no technical terms.
 *
 * @api
 */
interface FormSettingsSummaryInterface
{
    /**
     * Null when there is nothing to say.
     */
    public function summary(WizardFormInterface $form): ?SettingsSummary;
}
