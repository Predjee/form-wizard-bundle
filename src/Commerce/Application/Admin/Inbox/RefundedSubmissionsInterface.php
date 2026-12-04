<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Inbox;

/**
 * @internal
 */
interface RefundedSubmissionsInterface
{
    /**
     * @return list<string> uuids of the form's submissions with a refunded payment
     */
    public function refundedSubmissionsOf(string $formUuid): array;
}
