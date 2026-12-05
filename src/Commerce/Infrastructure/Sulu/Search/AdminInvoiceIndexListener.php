<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Search;

use CmsIg\Seal\Reindex\ReindexConfig;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\CreditNoteIssuedEvent;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\InvoiceIssuedEvent;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Indexes a new invoice or credit note, and reindexes the invoices of a deleted submission so the provider drops
 * their documents: the database unlinks them from the order, which Doctrine does not see.
 *
 * @internal
 */
final class AdminInvoiceIndexListener
{
    /**
     * @var list<string>
     */
    private array $unlinked = [];

    public function __construct(
        private readonly MessageBusInterface $messageBus,
        private readonly InvoiceRepositoryInterface $invoices,
    ) {
    }

    public function onIssued(InvoiceIssuedEvent|CreditNoteIssuedEvent $event): void
    {
        $this->reindex([$event->invoice->getId()]);
    }

    public function preRemove(PreRemoveEventArgs $args): void
    {
        $submission = $args->getObject();
        if (! $submission instanceof WizardSubmissionInterface) {
            return;
        }

        foreach ($this->invoices->forSubmissions([$submission->getUuid()])[$submission->getUuid()] ?? [] as $invoice) {
            $this->unlinked[] = $invoice->getId();
        }
    }

    public function postFlush(): void
    {
        if ($this->unlinked === []) {
            return;
        }

        $ids = $this->unlinked;
        $this->unlinked = [];
        $this->reindex($ids);
    }

    /**
     * @param list<string> $invoiceIds
     */
    private function reindex(array $invoiceIds): void
    {
        $this->messageBus->dispatch(
            ReindexConfig::create()
                ->withIndex(AdminInvoiceReindexProvider::INDEX)
                ->withIdentifiers(array_map(AdminInvoiceReindexProvider::identifier(...), $invoiceIds)),
        );
    }
}
