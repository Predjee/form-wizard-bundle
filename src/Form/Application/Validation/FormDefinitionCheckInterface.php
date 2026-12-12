<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Validation;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * Adds configuration problems of another context (for example the payment setup) to FormDefinitionValidator.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface FormDefinitionCheckInterface
{
    public const string TAG = 'yiggle_hive.definition_check';

    /**
     * @return list<string>
     */
    public function problems(FormInterface $form): array;
}
