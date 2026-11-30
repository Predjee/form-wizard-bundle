<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

/**
 * Thrown when an admin save starts from an older revision than the stored form, so it would overwrite another
 * editor's changes.
 *
 * @internal
 */
final class WizardFormRevisionConflict extends \RuntimeException
{
    public static function for(string $uuid, int $expected, int $actual): self
    {
        return new self(\sprintf('Wizard form "%s" is at revision %d, the save started from revision %d.', $uuid, $actual, $expected));
    }
}
