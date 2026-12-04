<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Security;

use Sulu\Component\Security\Authorization\AccessControl\AccessControlProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Sulu's Doctrine provider only accepts classes implementing its `SecuredEntityInterface`; this keeps that Sulu
 * type off the form entity and stores form permissions in the same table.
 *
 * @internal
 */
final readonly class FormAccessControlProvider implements AccessControlProviderInterface
{
    public function __construct(
        #[Autowire(service: 'sulu_security.doctrine_access_control_provider')]
        private AccessControlProviderInterface $doctrineProvider,
        #[Autowire(param: 'yiggle_form_wizard.model.form.class')]
        private string $formClass,
    ) {
    }

    #[\Override]
    public function setPermissions($type, $identifier, $permissions): void
    {
        $this->doctrineProvider->setPermissions($type, $identifier, $permissions);
    }

    #[\Override]
    public function getPermissions($type, $identifier, $system = null): array
    {
        return $this->doctrineProvider->getPermissions($type, $identifier, $system);
    }

    #[\Override]
    public function supports($type): bool
    {
        return \is_string($type) && is_a($type, $this->formClass, true);
    }
}
