<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Preview;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\Request;

/**
 * Remembers in the editor's session which forms they may preview, after they opened a signed preview link.
 *
 * @internal
 */
final readonly class FormPreviewAccess
{
    public const int LINK_LIFETIME = 300;

    public const int SESSION_LIFETIME = 3600;

    private const string SESSION_PREFIX = 'fw_form_preview_';

    public function __construct(
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    public function grant(Request $request, string $formUuid): void
    {
        $request->getSession()->set(self::SESSION_PREFIX . $formUuid, $this->clock->now()->getTimestamp() + self::SESSION_LIFETIME);
    }

    public function allows(Request $request, string $formUuid): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        $until = $request->getSession()->get(self::SESSION_PREFIX . $formUuid);

        return \is_int($until) && $until > $this->clock->now()->getTimestamp();
    }

    public function linkExpiresAt(): int
    {
        return $this->clock->now()->getTimestamp() + self::LINK_LIFETIME;
    }
}
