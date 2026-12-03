<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Flow;

/**
 * A data processor refuses the answers, for example a discount code another visitor took a moment earlier. Nothing is
 * stored; the visitor sees the message and can change their answers.
 *
 * @internal
 */
final class SubmittedDataRejected extends \RuntimeException
{
    /**
     * @param string $translationKey message for the visitor, in the `yiggle_form_wizard` domain
     */
    public function __construct(
        public readonly string $translationKey,
    ) {
        parent::__construct(\sprintf('The submitted answers were rejected: %s.', $translationKey));
    }
}
