<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\Inbox;

use Yiggle\Hive\Ordering\Application\OfflinePayment\UnpaidOfflineOrdersInterface;
use Yiggle\Hive\Submission\Application\Admin\Inbox\StillToDoInterface;

/**
 * @internal
 */
final readonly class UnpaidOrdersStillToDo implements StillToDoInterface
{
    public function __construct(
        private UnpaidOfflineOrdersInterface $unpaid,
    ) {
    }

    #[\Override]
    public function stillToDoOf(string $formUuid): array
    {
        return $this->unpaid->unpaidSubmissionsOf($formUuid);
    }
}
