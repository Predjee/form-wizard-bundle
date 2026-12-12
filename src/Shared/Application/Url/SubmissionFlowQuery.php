<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Application\Url;

/**
 * The query parameters the website flow reads itself.
 *
 * @internal
 */
final class SubmissionFlowQuery
{
    /**
     * Where to go after finishing.
     */
    public const string RETURN_TO = 'return_to';

    /**
     * The submission a payment provider returns to.
     */
    public const string SUBMISSION = 'hive_submission';

    /**
     * The form a payment provider returns to.
     */
    public const string FORM_ID = 'hive_form_id';

    /**
     * The signature of a signed link.
     */
    public const string SIGNATURE = 'hive_sig';

    /**
     * When a signed link expires; Symfony's UriSigner names it.
     */
    public const string EXPIRATION = '_expiration';

    /**
     * Names a form field's link parameter cannot take.
     */
    public const array RESERVED = [self::RETURN_TO, self::SUBMISSION, self::FORM_ID, self::SIGNATURE, self::EXPIRATION, 'id'];

    private function __construct()
    {
    }
}
