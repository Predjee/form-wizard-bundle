<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

/**
 * Sulu security context guarding the form definitions in the admin.
 *
 * @internal
 */
final class FormAdminPermissions
{
    public const string SECURITY_CONTEXT = 'yiggle.hive.forms';

    private function __construct()
    {
    }
}
