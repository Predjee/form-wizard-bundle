<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Message;

use Yiggle\FormWizardBundle\Submission\Application\Message\ProcessSubmission as MovedMessage;

/*
 * Keeps messages that were queued under the old class name deliverable. Remove in 0.8.
 */
class_alias(MovedMessage::class, 'Yiggle\FormWizardBundle\Message\ProcessSubmission');
