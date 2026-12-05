<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Kind;

/**
 * @internal
 */
final class UnknownFormKind extends \InvalidArgumentException
{
    public function __construct(
        public readonly string $key,
    ) {
        parent::__construct(\sprintf('There is no form kind "%s".', $key));
    }
}
