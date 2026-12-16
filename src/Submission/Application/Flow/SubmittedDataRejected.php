<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Flow;

/**
 * Such as a discount code another visitor took a moment earlier. Nothing is stored; the visitor sees the message and
 * can change the answers.
 *
 * @internal
 */
final class SubmittedDataRejected extends \RuntimeException
{
    /**
     * @param string $translationKey message for the visitor, in the `yiggle_hive` domain
     */
    public function __construct(
        public readonly string $translationKey,
    ) {
        parent::__construct(\sprintf('The submitted answers were rejected: %s.', $translationKey));
    }
}
