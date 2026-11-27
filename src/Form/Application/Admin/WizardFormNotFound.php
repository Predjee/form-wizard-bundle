<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

/**
 * Thrown when an admin write addresses a form that does not exist.
 *
 * @internal
 */
final class WizardFormNotFound extends \RuntimeException
{
    public static function withUuid(string $uuid): self
    {
        return new self(\sprintf('Wizard form "%s" not found.', $uuid));
    }
}
