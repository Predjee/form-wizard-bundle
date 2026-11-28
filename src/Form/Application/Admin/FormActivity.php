<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

/**
 * An admin change to a form for the activity log (ADR 004). Carries the uuid and title instead of the form, so a
 * removed form can still be described.
 *
 * @internal
 */
final readonly class FormActivity
{
    /**
     * @param array<string, mixed>|null $payload
     */
    private function __construct(
        public FormActivityType $type,
        public string $formUuid,
        public string $formTitle,
        public ?array $payload = null,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function created(string $formUuid, string $formTitle, array $payload): self
    {
        return new self(FormActivityType::Created, $formUuid, $formTitle, $payload);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function modified(string $formUuid, string $formTitle, array $payload): self
    {
        return new self(FormActivityType::Modified, $formUuid, $formTitle, $payload);
    }

    public static function removed(string $formUuid, string $formTitle): self
    {
        return new self(FormActivityType::Removed, $formUuid, $formTitle);
    }

    public static function restored(string $formUuid, string $formTitle): self
    {
        return new self(FormActivityType::Restored, $formUuid, $formTitle);
    }
}
