<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin\Inbox;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Work another context still expects on a submission, such as money that has not come in. Such a submission stays
 * under *To do* until that work is done, even when it is marked as handled.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface StillToDoInterface
{
    public const string TAG = 'yiggle_hive.still_to_do';

    /**
     * @return list<string> uuids of the form's submissions with work left
     */
    public function stillToDoOf(string $formUuid): array;
}
