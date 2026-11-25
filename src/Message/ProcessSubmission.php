<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Message;

use Yiggle\FormWizardBundle\Submission\Application\Message\ProcessSubmission as MovedMessage;

/*
 * Keeps messages that were queued under the v0.4.2 class name deliverable. Deprecated since 0.5, removed in 0.6.
 */
class_alias(MovedMessage::class, 'Yiggle\FormWizardBundle\Message\ProcessSubmission');
