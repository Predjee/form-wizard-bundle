<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\Inbox;

use Yiggle\Hive\Ordering\Application\ExtraPayment\ExtraPaymentsInterface;
use Yiggle\Hive\Submission\Application\Admin\Inbox\StillToDoInterface;

/**
 * @internal
 */
final readonly class ExtraPaymentsStillToDo implements StillToDoInterface
{
    public function __construct(
        private ExtraPaymentsInterface $extraPayments,
    ) {
    }

    #[\Override]
    public function stillToDoOf(string $formUuid): array
    {
        return $this->extraPayments->submissionsOf($formUuid);
    }
}
