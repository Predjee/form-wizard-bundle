<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

/**
 * @internal
 */
interface WizardFieldTypeRegistryInterface
{
    public function has(string $key): bool;

    public function get(string $key): WizardFieldTypeHandlerInterface;

    /**
     * @return array<string, WizardFieldTypeHandlerInterface>
     */
    public function all(): array;

    /**
     * False for a display-only type, which leaves nothing in submissions, mails, webhooks or exports.
     */
    public function takesAnswers(string $key): bool;
}
