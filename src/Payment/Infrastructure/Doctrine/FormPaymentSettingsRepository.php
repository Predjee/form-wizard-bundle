<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceMode;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;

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
    public function settingsFor(FormInterface $form): PaymentSettings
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
            ->setParameter('region', SalesRegion::Abroad)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    #[\Override]
    public function discountCodeCurrency(): ?string
    {
        /** @var list<string> $currencies */
        $currencies = $this->createQueryBuilder('entry')
            ->select('DISTINCT entry.settings.currency')
            ->where('entry.settings.discountCodesEnabled = true')
            ->setMaxResults(2)
            ->getQuery()
            ->getSingleColumnResult();

        return \count($currencies) === 1 ? $currencies[0] : null;
    }

    #[\Override]
    public function save(FormInterface $form, PaymentSettings $settings): void
    {
        $entry = $this->entry($form);
        if ($entry === null) {
            $this->getEntityManager()->persist(new FormPaymentSettings(Form::of($form), $settings));

            return;
        }

        $entry->change($settings);
    }

    /**
     * Looks in the unit of work first, so settings saved for a form that is not flushed yet are found.
     */
    private function entry(FormInterface $form): ?FormPaymentSettings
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
