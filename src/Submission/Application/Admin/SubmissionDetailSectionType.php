<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

/**
 * The kinds of section the inbox pane can render; each has one component in the admin.
 *
 * @internal
 */
enum SubmissionDetailSectionType: string
{
    case Notice = 'notice';
    case Answers = 'answers';
    case Money = 'money';
    case Documents = 'documents';
    case History = 'history';

    /**
     * Where the section sits in the pane; sections of the same type keep the order they were contributed in.
     */
    public function position(): int
    {
        return match ($this) {
            self::Notice => 10,
            self::Answers => 20,
            self::Money => 30,
            self::Documents => 40,
            self::History => 90,
        };
    }
}
