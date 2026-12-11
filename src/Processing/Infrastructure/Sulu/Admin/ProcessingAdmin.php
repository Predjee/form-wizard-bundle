<?php

declare(strict_types=1);

namespace Yiggle\Hive\Processing\Infrastructure\Sulu\Admin;

use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;
use Sulu\Bundle\AdminBundle\Admin\View\ToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;
use Yiggle\Hive\Processing\Application\Admin\ProcessingAdminKeys;
use Yiggle\Hive\Shared\Application\Admin\EmptyListState;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;

/**
 * Processing dashboard: a sub item of the shared "Forms" menu item with its own permission.
 *
 * @internal
 */
#[AutoconfigureTag('sulu.admin')]
final class ProcessingAdmin extends Admin
{
    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
    ) {
    }

    // After the form admin, which registers the parent menu item.
    #[\Override]
    public static function getPriority(): int
    {
        return 5;
    }

    #[\Override]
    public function configureNavigationItems(NavigationItemCollection $navigationItemCollection): void
    {
        if (! $this->canView() || ! $navigationItemCollection->has(FormAdminKeys::NAVIGATION_ITEM)) {
            return;
        }

        $item = new NavigationItem('yiggle_hive.processing.navigation');
        $item->setPosition(20);
        $item->setView(ProcessingAdminKeys::VIEW);
        $navigationItemCollection->get(FormAdminKeys::NAVIGATION_ITEM)->addChild($item);
    }

    // Outside the /hive path, so the "manage forms" item is not marked active on the dashboard.
    #[\Override]
    public function configureViews(ViewCollection $viewCollection): void
    {
        if (! $this->canView()) {
            return;
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(ProcessingAdminKeys::VIEW, '/form-processing', 'sulu_admin.tabs')
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(ProcessingAdminKeys::VIEW . '.overview', '/overview', ProcessingAdminKeys::OVERVIEW_VIEW_TYPE)
                ->setOption('tabTitle', 'yiggle_hive.processing.tabs.overview')
                ->setParent(ProcessingAdminKeys::VIEW)
        );

        $failedActions = [];
        if ($this->securityChecker->hasPermission(ProcessingAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT)) {
            $failedActions[] = new ToolbarAction('yiggle_hive.retry_failed_message');
        }
        if ($this->securityChecker->hasPermission(ProcessingAdminKeys::SECURITY_CONTEXT, PermissionTypes::DELETE)) {
            $failedActions[] = new ToolbarAction('sulu_admin.delete');
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createListViewBuilder(ProcessingAdminKeys::VIEW . '.failed', '/failed')
                ->setResourceKey(ProcessingAdminKeys::RESOURCE_KEY_FAILED_MESSAGES)
                ->setListKey(ProcessingAdminKeys::LIST_KEY_FAILED_MESSAGES)
                ->setTabTitle('yiggle_hive.processing.tabs.failed')
                ->addListAdapters([EmptyListState::ADAPTER])
                ->addAdapterOptions(EmptyListState::allClear(
                    'yiggle_hive.processing.failed_empty',
                    'yiggle_hive.processing.failed_empty_next',
                )->adapterOptions())
                ->addToolbarActions($failedActions)
                ->disableSearching()
                ->disablePagination()
                ->disableColumnOptions()
                ->setParent(ProcessingAdminKeys::VIEW)
        );

        $unconfirmedActions = $this->securityChecker->hasPermission(SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT)
            ? [new ToolbarAction('yiggle_hive.resend_confirmation')]
            : [];

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createListViewBuilder(ProcessingAdminKeys::VIEW . '.unconfirmed', '/unconfirmed')
                ->setResourceKey(ProcessingAdminKeys::RESOURCE_KEY_UNCONFIRMED)
                ->setListKey(ProcessingAdminKeys::LIST_KEY_UNCONFIRMED)
                ->setTabTitle('yiggle_hive.processing.tabs.unconfirmed')
                ->addListAdapters([EmptyListState::ADAPTER])
                ->addAdapterOptions(EmptyListState::allClear(
                    'yiggle_hive.processing.unconfirmed_empty',
                    'yiggle_hive.processing.unconfirmed_empty_next',
                )->adapterOptions())
                ->addToolbarActions($unconfirmedActions)
                ->disableSearching()
                ->disablePagination()
                ->disableColumnOptions()
                ->setParent(ProcessingAdminKeys::VIEW)
        );
    }

    #[\Override]
    public function getSecurityContexts(): array
    {
        return [
            'Sulu' => [
                FormAdminKeys::SECURITY_GROUP => [
                    ProcessingAdminKeys::SECURITY_CONTEXT => [
                        PermissionTypes::VIEW,
                        PermissionTypes::EDIT,
                        PermissionTypes::DELETE,
                    ],
                ],
            ],
        ];
    }

    private function canView(): bool
    {
        return $this->securityChecker->hasPermission(ProcessingAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW);
    }
}
