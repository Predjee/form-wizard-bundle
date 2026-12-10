<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\Hive\Commerce\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Commerce\Domain\Model\InvoiceMode;
use Yiggle\Hive\Commerce\Domain\Model\PaymentMode;
use Yiggle\Hive\Commerce\Domain\Model\PaymentSettings;
use Yiggle\Hive\Commerce\Domain\Model\SalesRegion;
use Yiggle\Hive\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;

/**
 * @internal
 *
 * @extends ServiceEntityRepository<FormPaymentSettings>
 */
final class FormPaymentSettingsRepository extends ServiceEntityRepository implements FormPaymentSettingsRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FormPaymentSettings::class);
    }

    #[\Override]
    public function settingsFor(WizardFormInterface $form): PaymentSettings
    {
        return $this->entry($form)?->getSettings() ?? new PaymentSettings();
    }

    #[\Override]
    public function anySendsInvoices(): bool
    {
        return $this->createQueryBuilder('entry')
            ->select('1')
            ->where('entry.settings.invoiceMode = :invoices')
            ->andWhere('entry.settings.paymentMode = :online')
            ->setParameter('invoices', InvoiceMode::OnPayment)
            ->setParameter('online', PaymentMode::Online)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    #[\Override]
    public function anySellsAcrossBorders(): bool
    {
        return $this->createQueryBuilder('entry')
            ->select('1')
            ->where('entry.settings.supplyKind IN (:kinds)')
            ->setParameter('kinds', SupplyKind::followingTheThreshold())
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    #[\Override]
    public function anySellsWhereRegisteredOutsideEu(): bool
    {
        return $this->createQueryBuilder('entry')
            ->select('1')
            ->where('entry.settings.supplyKind IN (:kinds)')
            ->andWhere('entry.settings.salesRegion = :region')
            ->setParameter('kinds', SupplyKind::taxedWhereRegisteredOutsideEu())
            ->setParameter('region', SalesRegion::EuropeanUnion)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    #[\Override]
    public function save(WizardFormInterface $form, PaymentSettings $settings): void
    {
        $entry = $this->entry($form);
        if ($entry === null) {
            $this->getEntityManager()->persist(new FormPaymentSettings($form, $settings));

            return;
        }

        $entry->change($settings);
    }

    /**
     * Looks in the unit of work first, so settings saved for a form that is not flushed yet are found.
     */
    private function entry(WizardFormInterface $form): ?FormPaymentSettings
    {
        $em = $this->getEntityManager();
        foreach ($em->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof FormPaymentSettings && $entity->getForm() === $form) {
                return $entity;
            }
        }

        return $this->find([
            'form' => $form->getUuid(),
        ]);
    }
}
