<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin;

/**
 * Records admin changes to discount codes and series; the entries are written after the admin request is flushed
 * (ADR 004).
 *
 * @internal
 */
interface CommerceActivityLogInterface
{
    public function record(CommerceActivity $activity): void;
}
