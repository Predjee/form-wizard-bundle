<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Upload\Infrastructure\Session;

use Symfony\Component\HttpFoundation\RequestStack;
use Yiggle\FormWizardBundle\Upload\Application\Storage\UploadOwnershipInterface;
use Yiggle\FormWizardBundle\Upload\Domain\Model\FileReference;

/**
 * Keeps the visitor's uploads in their session.
 *
 * @internal
 */
final readonly class SessionUploadOwnership implements UploadOwnershipInterface
{
    private const string KEY = 'yiggle_form_wizard.uploads';

    private const int LIMIT = 200;

    public function __construct(
        private RequestStack $requestStack,
    ) {
    }

    #[\Override]
    public function own(FileReference $file): void
    {
        $session = $this->requestStack->getSession();
        $owned = $session->get(self::KEY, []);
        $owned = \is_array($owned) ? $owned : [];
        $owned[$file->id] = $file->toArray();
        $session->set(self::KEY, \array_slice($owned, -self::LIMIT, null, true));
    }

    #[\Override]
    public function get(string $id): ?FileReference
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null || ! $request->hasSession()) {
            return null;
        }

        $owned = $request->getSession()->get(self::KEY, []);
        $entry = \is_array($owned) ? ($owned[$id] ?? null) : null;

        return \is_array($entry) ? FileReference::fromArray($entry) : null;
    }
}
