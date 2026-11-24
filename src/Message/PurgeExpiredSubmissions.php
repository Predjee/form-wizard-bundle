<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Message;

use Yiggle\FormWizardBundle\Submission\Application\Message\PurgeExpiredSubmissions as MovedMessage;

/*
 * Keeps messages that were queued under the old class name deliverable. Remove in 0.8.
 */
class_alias(MovedMessage::class, 'Yiggle\FormWizardBundle\Message\PurgeExpiredSubmissions');
