<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\OfflinePayment;

/**
 * @internal
 */
interface UnpaidOfflineOrdersInterface
{
    /**
     * @return list<string> uuids of the form's completed submissions whose order still waits for its money
     */
    public function unpaidSubmissionsOf(string $formUuid): array;
}
