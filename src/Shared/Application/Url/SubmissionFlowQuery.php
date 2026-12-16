<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Application\Url;

/**
 * @internal
 */
final class SubmissionFlowQuery
{
    public const string RETURN_TO = 'return_to';

    public const string SUBMISSION = 'hive_submission';

    public const string FORM_ID = 'hive_form_id';

    public const string SIGNATURE = 'hive_sig';

    /**
     * Named by Symfony's UriSigner.
     */
    public const string EXPIRATION = '_expiration';

    public const array RESERVED = [self::RETURN_TO, self::SUBMISSION, self::FORM_ID, self::SIGNATURE, self::EXPIRATION, 'id'];

    private function __construct()
    {
    }
}
