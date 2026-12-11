<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Submission;

use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

/**
 * Builds a submission in one expression, for fixtures that persist it right away.
 */
final class Submissions
{
    /**
     * @param array<string, mixed> $data
     */
    public static function make(FormInterface $form, ?string $uuid = null, array $data = [], SubmissionStatus $status = SubmissionStatus::Submitted, ?int $totalMinor = null, ?string $returnUrl = null): Submission
    {
        $submission = new Submission(Form::of($form), $uuid);
        $submission->recordAnswers($data, SearchText::none(), AnswerKeys::none());
        if ($totalMinor !== null) {
            $submission->price($totalMinor, 'EUR');
        }
        $submission->returnTo($returnUrl);
        SubmissionStatuses::put($submission, $status);

        return $submission;
    }
}
