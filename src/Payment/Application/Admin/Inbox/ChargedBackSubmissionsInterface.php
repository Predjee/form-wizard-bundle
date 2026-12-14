<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application\Admin\Inbox;

/**
 * @internal
 */
interface ChargedBackSubmissionsInterface
{
    /**
     * @return list<string> uuids of the form's submissions with a charged-back payment
     */
    public function chargedBackSubmissionsOf(string $formUuid): array;
}
