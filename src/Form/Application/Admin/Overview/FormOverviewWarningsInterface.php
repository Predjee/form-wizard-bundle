<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Overview;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * Adds warnings of one context to the form overview (ADR 017). Returns only what the current user may see.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface FormOverviewWarningsInterface
{
    public const string TAG = 'yiggle_form_wizard.admin.overview_warnings';

    /**
     * @return list<OverviewWarning>
     */
    public function warnings(WizardFormInterface $form): array;
}
