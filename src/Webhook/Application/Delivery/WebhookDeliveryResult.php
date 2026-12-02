<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Application\Delivery;

/**
 * What happened to one post to a webhook: the receiver's status code, or why it failed.
 *
 * @internal
 */
final readonly class WebhookDeliveryResult
{
    private function __construct(
        public ?int $statusCode,
        public ?string $error,
        public int $durationMs,
        public bool $refused,
    ) {
    }

    public static function answered(int $statusCode, int $durationMs): self
    {
        $error = $statusCode < 200 || $statusCode >= 300 ? \sprintf('The receiver answered %d.', $statusCode) : null;

        return new self($statusCode, $error, $durationMs, false);
    }

    public static function failed(string $error, int $durationMs): self
    {
        return new self(null, mb_substr($error, 0, 500), $durationMs, false);
    }

    /**
     * The address is not allowed (ADR 006), so nothing was sent and retrying cannot help.
     */
    public static function refused(): self
    {
        return new self(null, 'Not an https address on the internet.', 0, true);
    }

    public function isSuccessful(): bool
    {
        return $this->error === null;
    }
}
