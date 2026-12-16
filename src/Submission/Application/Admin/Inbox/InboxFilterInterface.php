<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin\Inbox;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListFilter;

/**
 * Order the chips with `#[AsTaggedItem(priority: ...)]`, highest first.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface InboxFilterInterface
{
    public const string TAG = 'yiggle_hive.inbox_filter';

    /**
     * Used in the request (`?chip=`) and the response.
     */
    public function key(): string;

    /**
     * Translation key in the `admin` domain.
     */
    public function label(): string;

    /**
     * A chip not offered filters nothing.
     */
    public function isOfferedFor(FormInterface $form): bool;

    public function filter(string $formUuid): SubmissionListFilter;
}
