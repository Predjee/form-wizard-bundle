<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

/**
 * @internal
 */
interface FieldTypeRegistryInterface
{
    public function has(string $key): bool;

    public function get(string $key): FieldTypeHandlerInterface;

    /**
     * @return array<string, FieldTypeHandlerInterface>
     */
    public function all(): array;

    /**
     * A display-only type leaves nothing in submissions, mails, webhooks or exports.
     */
    public function takesAnswers(string $key): bool;

    /**
     * See `FieldTypePart`.
     */
    public function hasPart(string $tag, string $key): bool;
}
