<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Webhook;

/**
 * Webhooks only go to public https addresses. This check runs on save; at send time the HTTP client also
 * refuses private and reserved IP addresses after DNS resolution, so a hostname cannot point inwards later.
 *
 * @internal
 */
final class WebhookUrlPolicy
{
    public static function isAllowed(string $url): bool
    {
        $parts = parse_url($url);
        if (! \is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $host = strtolower(trim($parts['host'] ?? '', '[]'));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }

        if (filter_var($host, \FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, \FILTER_VALIDATE_IP, \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        return str_contains($host, '.');
    }
}
