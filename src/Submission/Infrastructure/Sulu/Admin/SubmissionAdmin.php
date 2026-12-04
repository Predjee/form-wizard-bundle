<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Sulu\Admin;

use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;

/**
 * Submissions tab on a form, shown as the inbox (FW-996). It shows personal data, so it has its own permission next to
 * managing forms.
 *
 * @internal
 */
#[AutoconfigureTag('sulu.admin')]
final class SubmissionAdmin extends Admin
{
    private const string VIEW = FormAdminKeys::EDIT_VIEW . '.submissions';

    private const string INBOX_VIEW_TYPE = 'yiggle_form_wizard.inbox';

    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
    ) {
    }

    // After the form admin, whose views and menu item this admin extends.
    #[\Override]
    public static function getPriority(): int
    {
        return 30;
    }

    #[\Override]
    public function configureNavigationItems(NavigationItemCollection $navigationItemCollection): void
    {
        if (! $navigationItemCollection->has(FormAdminKeys::NAVIGATION_ITEM)) {
            return;
        }

        $navigationItemCollection->get(FormAdminKeys::NAVIGATION_ITEM)
            ->findChildren(new NavigationItem(FormAdminKeys::NAVIGATION_MANAGE))
            ?->addChildView(self::VIEW);
    }

    #[\Override]
    public function configureViews(ViewCollection $viewCollection): void
    {
        if (
            ! $this->securityChecker->hasPermission(FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::VIEW)
            || ! $this->securityChecker->hasPermission(SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)
        ) {
            return;
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(self::VIEW, '/submissions', self::INBOX_VIEW_TYPE)
                ->setOption('tabTitle', 'yiggle_form_wizard.submission.tab')
                ->setOption('tabOrder', FormAdminKeys::TAB_SUBMISSIONS)
                ->setOption('resourceKey', SubmissionAdminKeys::RESOURCE_KEY)
                ->setOption('editable', $this->securityChecker->hasPermission(SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT))
                ->setOption('deletable', $this->securityChecker->hasPermission(SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::DELETE))
                ->setOption('exportable', $this->securityChecker->hasPermission(SubmissionAdminKeys::EXPORT_SECURITY_CONTEXT, PermissionTypes::VIEW))
                ->setParent(FormAdminKeys::EDIT_VIEW)
        );
    }

    #[\Override]
    public function getSecurityContexts(): array
    {
        return [
            'Sulu' => [
                'Form Wizard' => [
                    SubmissionAdminKeys::SECURITY_CONTEXT => [
                        PermissionTypes::VIEW,
                        PermissionTypes::EDIT,
                        PermissionTypes::DELETE,
                    ],
                    SubmissionAdminKeys::EXPORT_SECURITY_CONTEXT => [PermissionTypes::VIEW],
                ],
            ],
        ];
    }
}
