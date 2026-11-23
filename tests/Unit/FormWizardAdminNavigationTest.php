<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardAdmin;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardKeys;
use Yiggle\FormWizardBundle\Tests\Security\TestSecurityChecker;

final class FormWizardAdminNavigationTest extends TestCase
{
    public function testManageAndProcessingAreSubItemsOfOneMenuItem(): void
    {
        $parent = $this->navigation(new TestSecurityChecker());

        self::assertNotNull($parent);
        self::assertNull($parent->getView());
        self::assertSame(
            [FormWizardKeys::ROOT_VIEW, FormWizardKeys::PROCESSING_VIEW],
            array_map(static fn (NavigationItem $child): ?string => $child->getView(), $parent->getChildren()),
        );
        self::assertContains(FormWizardKeys::EDIT_VIEW . '.steps', $parent->getChildren()[0]->getChildViews());
    }

    public function testProcessingIsHiddenWithoutItsPermission(): void
    {
        $security = $this->createStub(SecurityCheckerInterface::class);
        $security->method('hasPermission')->willReturnCallback(
            static fn (mixed $subject, string $permission): bool => $subject !== FormWizardKeys::PROCESSING_SECURITY_CONTEXT || $permission !== PermissionTypes::VIEW,
        );

        $parent = $this->navigation($security);

        self::assertNotNull($parent);
        self::assertSame(
            [FormWizardKeys::ROOT_VIEW],
            array_map(static fn (NavigationItem $child): ?string => $child->getView(), $parent->getChildren()),
        );
    }

    private function navigation(SecurityCheckerInterface $security): ?NavigationItem
    {
        $collection = new NavigationItemCollection();
        new FormWizardAdmin($this->createStub(ViewBuilderFactoryInterface::class), $security)
            ->configureNavigationItems($collection);

        return $collection->has('yiggle_form_wizard.navigation.forms') ? $collection->get('yiggle_form_wizard.navigation.forms') : null;
    }
}
