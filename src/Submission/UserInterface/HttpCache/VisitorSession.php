<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\HttpCache;

use Symfony\Component\HttpFoundation\Request;

/**
 * Reading a session the visitor does not have yet starts one, and Symfony then sends the page private. A visitor's
 * first view of a form must stay session-free so a shared cache can keep it (ADR 018).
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
