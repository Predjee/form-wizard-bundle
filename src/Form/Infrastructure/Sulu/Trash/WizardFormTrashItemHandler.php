<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Trash;

use Sulu\Bundle\TrashBundle\Application\RestoreConfigurationProvider\RestoreConfiguration;
use Sulu\Bundle\TrashBundle\Application\RestoreConfigurationProvider\RestoreConfigurationProviderInterface;
use Sulu\Bundle\TrashBundle\Application\TrashItemHandler\RemoveTrashItemHandlerInterface;
use Sulu\Bundle\TrashBundle\Application\TrashItemHandler\RestoreTrashItemHandlerInterface;
use Sulu\Bundle\TrashBundle\Application\TrashItemHandler\StoreTrashItemHandlerInterface;
use Sulu\Bundle\TrashBundle\Domain\Model\TrashItemInterface;
use Sulu\Bundle\TrashBundle\Domain\Repository\TrashItemRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormActivity;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormActivityLogInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormPageCacheInvalidatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormNotFound;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;

/**
 * Sulu trash for forms (ADR 004 §3). The form is only marked trashed, so the trash item holds nothing but its uuid:
 * submissions, files, payments and mails stay in place. Restoring clears the mark; removing the trash item deletes
 * the form for good, which removes its submissions and files as before.
 *
 * Sulu's trash controller flushes after restore and remove; the remove message handler is flushed by the bus.
 *
 * @internal
 */
final readonly class WizardFormTrashItemHandler implements StoreTrashItemHandlerInterface, RestoreTrashItemHandlerInterface, RemoveTrashItemHandlerInterface, RestoreConfigurationProviderInterface
{
    public function __construct(
        private TrashItemRepositoryInterface $trashItems,
        private WizardFormRepositoryInterface $forms,
        private FormActivityLogInterface $activity,
        private FormPageCacheInvalidatorInterface $pageCache,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     */
    #[\Override]
    public function store(object $resource, array $options = []): TrashItemInterface
    {
        if (! $resource instanceof WizardFormInterface || ! $resource->isTrashed()) {
            throw new \InvalidArgumentException(\sprintf('Only a trashed %s can be stored in the trash.', WizardFormInterface::class));
        }

        return $this->trashItems->create(
            FormAdminKeys::RESOURCE_KEY,
            $resource->getUuid(),
            $resource->getTitle(),
            [],
            null,
            $options,
            FormAdminPermissions::SECURITY_CONTEXT,
            null,
            null,
        );
    }

    /**
     * @param array<string, mixed> $restoreFormData
     */
    #[\Override]
    public function restore(TrashItemInterface $trashItem, array $restoreFormData = []): \Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Trash\RestoredWizardForm
    {
        $form = $this->forms->findTrashedByUuid($trashItem->getResourceId())
            ?? throw WizardFormNotFound::withUuid($trashItem->getResourceId());
        $form->restoreFromTrash();
        $this->activity->record(FormActivity::restored($form->getUuid(), $form->getTitle()));
        $this->pageCache->invalidate($form->getUuid());

        return new RestoredWizardForm($form->getUuid());
    }

    /**
     * Removed by hand from the database already: the trash item can go, there is nothing left to delete.
     */
    #[\Override]
    public function remove(TrashItemInterface $trashItem): void
    {
        $form = $this->forms->findTrashedByUuid($trashItem->getResourceId());
        if ($form !== null) {
            $this->forms->remove($form);
        }
    }

    #[\Override]
    public function getConfiguration(): RestoreConfiguration
    {
        return new RestoreConfiguration(null, FormAdminKeys::EDIT_VIEW, [
            'id' => 'id',
        ]);
    }

    #[\Override]
    public static function getResourceKey(): string
    {
        return FormAdminKeys::RESOURCE_KEY;
    }
}
