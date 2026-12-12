<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Completion;

use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * The page a form sends visitors to once they finished it.
 *
 * @internal
 */
interface AfterSendingPageInterface
{
    /**
     * @return string|null the absolute address, or null to show the thank-you step (no page chosen, or it is gone)
     */
    public function urlOf(FormInterface $form): ?string;
}
