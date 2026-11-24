<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardAdmin;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardKeys;

final class FormWizardAdminSecurityTest extends TestCase
{
    public function testItRegistersFormSubmissionAndProcessingSecurityContexts(): void
    {
        $admin = new FormWizardAdmin(
            $this->createStub(ViewBuilderFactoryInterface::class),
            $this->createStub(SecurityCheckerInterface::class)
        );

        $contexts = $admin->getSecurityContexts()['Sulu']['Form Wizard'];

        self::assertSame(
            [PermissionTypes::VIEW, PermissionTypes::ADD, PermissionTypes::EDIT, PermissionTypes::DELETE],
            $contexts[FormWizardKeys::SECURITY_CONTEXT]
        );
        self::assertSame(
            [PermissionTypes::VIEW, PermissionTypes::EDIT, PermissionTypes::DELETE],
            $contexts[FormWizardKeys::SUBMISSIONS_SECURITY_CONTEXT]
        );
        self::assertSame(
            [PermissionTypes::VIEW, PermissionTypes::EDIT, PermissionTypes::DELETE],
            $contexts[FormWizardKeys::PROCESSING_SECURITY_CONTEXT]
        );
    }
}
