<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin;

use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;

/**
 * @internal
 */
final class SubmissionAdminKeys
{
    public const string SECURITY_CONTEXT = 'yiggle.hive.submissions';

    /**
     * An export moves personal data out of the admin in bulk, so viewing submissions does not imply it.
     */
    public const string EXPORT_SECURITY_CONTEXT = 'yiggle.hive.submissions_export';

    public const string RESOURCE_KEY = 'hive_submissions';

    public const string LIST_KEY = 'hive_submissions_list';

    /**
     * The `submission` attribute selects one submission.
     */
    public const string INBOX_VIEW = FormAdminKeys::EDIT_VIEW . '.submissions';

    private function __construct()
    {
    }
}
