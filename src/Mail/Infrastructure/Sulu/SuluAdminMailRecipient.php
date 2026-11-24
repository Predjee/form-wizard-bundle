<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu;

use Sulu\Bundle\SecurityBundle\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\AdminMailRecipientInterface;

/**
 * @internal
 */
final readonly class SuluAdminMailRecipient implements AdminMailRecipientInterface
{
    public function __construct(
        private TokenStorageInterface $tokenStorage,
    ) {
    }

    public function current(): ?string
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        if (! $user instanceof User) {
            return null;
        }

        $email = $user->getEmail() ?: $user->getContact()?->getMainEmail();

        return \is_string($email) && filter_var($email, \FILTER_VALIDATE_EMAIL) ? $email : null;
    }
}
