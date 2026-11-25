<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Security;

/**
 * Scheme, host and port of an absolute http(s) URL, used to build links in mails sent without a request.
 *
 * @internal
 */
final class UrlOrigin
{
    public static function of(?string $url): ?string
    {
        $parts = parse_url((string) $url);
        if (! \is_array($parts) || ! isset($parts['scheme'], $parts['host']) || ! \in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        return strtolower($parts['scheme']) . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }
}
