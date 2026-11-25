<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\FieldType;

use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Shared\Domain\Types;

/**
 * @phpstan-import-type Config from Types
 *
 * @api
 */
interface WizardFieldTypeHandlerInterface extends AdminComplexityAwareInterface
{
    /**
     * @return list<ConditionOperator>
     */
    public function getSupportedConditionOperators(): array;

    /**
     * @return class-string
     */
    public function getSymfonyType(): string;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getSuluProperties(): array;

    /**
     * @param Config $config
     * @return array<string, mixed>
     */
    public function buildSymfonyOptions(array $config): array;

    /**
     * @param Config $config
     * @return list<object>
     */
    public function getConstraints(array $config): array;
}
