<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\HttpCache;

use Symfony\Component\HttpFoundation\Request;

/**
 * Reading a session the visitor does not have starts one, and Symfony then sends the page private. A first view must
 * stay session-free so a shared cache can keep it.
 *
 * @internal
 */
final class VisitorSession
{
    public static function exists(?Request $request): bool
    {
        if ($request === null || ! $request->hasSession()) {
            return false;
        }

        return $request->hasPreviousSession() || $request->getSession()->isStarted();
    }
}
