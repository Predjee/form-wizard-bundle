<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Message;

use Yiggle\FormWizardBundle\Submission\Application\Message\ProcessSubmission as MovedMessage;

/*
 * Keeps messages that were queued under the v0.4.2 class name deliverable. Autoloaded only when such a message
 * is decoded or the old name is used in host code.
 */
trigger_deprecation('yiggle/form-wizard-bundle', '0.5', 'The "%s" class is deprecated, use "%s" instead; it will be removed in 0.6. Consume or retry the queued v0.4.2 messages before upgrading to 0.6.', 'Yiggle\FormWizardBundle\Message\ProcessSubmission', MovedMessage::class);

class_alias(MovedMessage::class, 'Yiggle\FormWizardBundle\Message\ProcessSubmission');
