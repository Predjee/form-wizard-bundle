<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\FieldValue;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;

interface FieldValueMapperInterface
{
    public function map(WizardField $field, mixed $value): mixed;

    /**
     * @param array<string, mixed> $config
     * @param array<int, mixed> $options
     * @param array<int, array<string, mixed>> $rowFields
     */
    public function mapFromConfig(mixed $value, array $config, array $options = [], array $rowFields = []): mixed;
}
