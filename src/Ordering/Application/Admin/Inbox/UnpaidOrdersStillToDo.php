<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\Inbox;

use Yiggle\Hive\Ordering\Application\OfflinePayment\UnpaidOfflineOrdersInterface;
use Yiggle\Hive\Submission\Application\Admin\Inbox\StillToDoInterface;

/**
 * Money paid outside the site that has not come in keeps the submission under *To do*.
 *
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
