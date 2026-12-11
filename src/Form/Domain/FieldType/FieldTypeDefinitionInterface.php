<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Shared\Domain\Types;

/**
 * What a field type is: the rules its answers follow and where it may be used.
 *
 * @phpstan-import-type Config from Types
 *
 * @api
 */
interface FieldTypeDefinitionInterface
{
    /**
     * @return list<ConditionOperator>
     */
    public function getSupportedConditionOperators(): array;

    /**
     * @param Config $config
     * @return list<object> Symfony Validator constraints for one answer
     */
    public function getConstraints(array $config): array;

    public function isAllowedInsideRepeatableGroup(): bool;

    /**
     * False for a type that only shows something, such as text or an image: it leaves nothing in submissions, mails,
     * webhooks and exports.
     */
    public function takesAnswers(): bool;

    /**
     * What a condition or an export filter compares the answer with.
     */
    public function getValueKind(): FieldValueKind;

    /**
     * The roles a field of this type may hold, such as billing country or tax number.
     *
     * @return list<FieldRole>
     */
    public function getFieldRoles(): array;
}
