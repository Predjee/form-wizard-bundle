<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Sulu\Admin;

use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;
use Sulu\Bundle\AdminBundle\Admin\View\FormViewBuilderInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;

/**
 * Submissions tab on a form. The list shows personal data, so it has its own permission next to managing forms.
 *
 * @internal
 */
#[AutoconfigureTag('sulu.admin')]
final class SubmissionAdmin extends Admin
{
    private const string VIEW = FormAdminKeys::EDIT_VIEW . '.submissions';

    private const string SETTINGS_VIEW = FormAdminKeys::EDIT_VIEW . '.details';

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
        $this->configureExportAction($viewCollection);

        if (
            ! $this->securityChecker->hasPermission(FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::VIEW)
            || ! $this->securityChecker->hasPermission(SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)
        ) {
            return;
        }

        $canEdit = $this->securityChecker->hasPermission(SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT);
        $canDelete = $this->securityChecker->hasPermission(SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::DELETE);

        $listActions = [new ToolbarAction('yiggle_form_wizard.open_submission', [
            'editable' => $canEdit,
        ])];
        if ($canEdit) {
            $listActions[] = new ToolbarAction('yiggle_form_wizard.resend_confirmation');
        }
        if ($canDelete) {
            $listActions[] = new ToolbarAction('sulu_admin.delete');
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createListViewBuilder(self::VIEW, '/submissions')
                ->setResourceKey(SubmissionAdminKeys::RESOURCE_KEY)
                ->setListKey(SubmissionAdminKeys::LIST_KEY)
                ->setTabTitle('yiggle_form_wizard.submission.tab')
                ->setTabOrder(FormAdminKeys::TAB_SUBMISSIONS)
                ->addListAdapters(['table'])
                ->addRouterAttributesToListRequest(['id'])
                ->addToolbarActions($listActions)
                ->disableColumnOptions()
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

    /**
     * The export action sits on the form's settings tab, which the form admin registers before this one.
     */
    private function configureExportAction(ViewCollection $viewCollection): void
    {
        if (
            ! $viewCollection->has(self::SETTINGS_VIEW)
            || ! $this->securityChecker->hasPermission(SubmissionAdminKeys::EXPORT_SECURITY_CONTEXT, PermissionTypes::VIEW)
        ) {
            return;
        }

        $settings = $viewCollection->get(self::SETTINGS_VIEW);
        if ($settings instanceof FormViewBuilderInterface) {
            $settings->addToolbarActions([new ToolbarAction('yiggle_form_wizard.export')]);
        }
    }
}
