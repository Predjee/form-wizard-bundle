<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Search;

use CmsIg\Seal\Reindex\ReindexConfig;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Activity\WizardFormActivityEvent;

/**
 * Keeps a form's admin search document in step with its activity: created, changed, trashed and restored forms are
 * reindexed, and the provider leaves trashed ones out so their document is deleted.
 *
 * @internal
 */
final readonly class AdminFormIndexListener
{
    public function __construct(
        private MessageBusInterface $messageBus,
    ) {
    }

    public function __invoke(WizardFormActivityEvent $event): void
    {
        $this->messageBus->dispatch(
            ReindexConfig::create()
                ->withIndex(AdminFormReindexProvider::INDEX)
                ->withIdentifiers([AdminFormReindexProvider::identifier($event->getResourceId())]),
        );
    }
}
