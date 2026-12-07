<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Content;

/**
 * Keys under which forms are referenced from CMS content.
 *
 * @internal
 */
final class FormContentKeys
{
    /**
     * Resource loader that resolves a form selection on a page.
     */
    public const string RESOURCE_LOADER = 'hive_forms';

    private function __construct()
    {
    }
}
