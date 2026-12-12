<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Submission;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Completion\AfterSendingPageInterface;

/**
 * The site's published pages by uuid, for a kernel without Sulu.
 */
final readonly class PublishedPages implements AfterSendingPageInterface
{
    public const string THANKS = 'thanks-page';

    public const string THANKS_URL = 'http://localhost/thanks';

    #[\Override]
    public function urlOf(FormInterface $form): ?string
    {
        $messages = $form->getCompletionMessages();

        return $messages->sendsVisitorsAway() && ($messages->getSuccessLink()['href'] ?? null) === self::THANKS ? self::THANKS_URL : null;
    }
}
