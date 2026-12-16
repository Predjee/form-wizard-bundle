<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Validation;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * Such as the payment setup.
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
