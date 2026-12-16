<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Settings;

use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * Plain words for an editor, no technical terms.
 *
 * @api
 */
interface FormSettingsSummaryInterface
{
    /**
     * Null when there is nothing to say.
     */
    public function summary(FormInterface $form): ?SettingsSummary;
}
