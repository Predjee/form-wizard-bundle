<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\Inbox;

use Yiggle\Hive\Ordering\Application\ExtraPayment\ExtraPaymentsInterface;
use Yiggle\Hive\Submission\Application\Admin\Inbox\StillToDoInterface;

/**
 * Money the order does not keep keeps the submission under *To do* until it is sent back.
 *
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
