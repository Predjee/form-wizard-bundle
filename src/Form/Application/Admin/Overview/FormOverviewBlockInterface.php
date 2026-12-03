<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Overview;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * One block of data on the form overview (ADR 017), contributed by the context that owns the data.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface FormOverviewBlockInterface
{
    public const string TAG = 'yiggle_form_wizard.admin.overview_block';

    public static function key(): string;

    /**
     * The block's data, or null when the current user may not see it.
     *
     * @return array<string, mixed>|null
     */
    public function read(WizardFormInterface $form): ?array;
}
