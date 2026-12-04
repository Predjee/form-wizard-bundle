<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin\Inbox;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionListFilter;

/**
 * One filter chip above the inbox list. Order the chips with `#[AsTaggedItem(priority: ...)]`, highest first.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface InboxFilterInterface
{
    public const string TAG = 'yiggle_form_wizard.inbox_filter';

    /**
     * Stable key used in the request (`?chip=`) and the response.
     */
    public function key(): string;

    /**
     * Translation key in the `admin` domain.
     */
    public function label(): string;

    public function filter(string $formUuid): SubmissionListFilter;
}
