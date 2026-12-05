<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Kind;

/**
 * A step every form of a kind keeps. The key marks the step in the database, so it must not change once forms of the
 * kind exist; the title is the step's first title, which the editor may change.
 *
 * @api
 */
final readonly class RequiredStep
{
    private const string KEY = '/^[a-z0-9_]{1,64}$/D';

    public function __construct(
        public string $key,
        public string $title,
    ) {
        if (preg_match(self::KEY, $key) !== 1) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a valid required step key: use 1 to 64 lowercase letters, digits and _.', $key));
        }
        if (trim($title) === '') {
            throw new \InvalidArgumentException(\sprintf('The required step "%s" needs a title.', $key));
        }
    }
}
