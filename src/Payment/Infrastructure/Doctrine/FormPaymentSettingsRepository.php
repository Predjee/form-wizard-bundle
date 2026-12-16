<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceMode;
use Yiggle\Hive\Payment\Application\PaymentProviderRegistryInterface;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsStoreInterface;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;

/**
 * @internal
 *
 * @extends ServiceEntityRepository<FormPaymentSettings>
 */
final class FormPaymentSettingsRepository extends ServiceEntityRepository implements FormPaymentSettingsStoreInterface
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly PaymentProviderRegistryInterface $providers,
    ) {
        parent::__construct($registry, FormPaymentSettings::class);
    }

    #[\Override]
    public function settingsFor(FormInterface $form): PaymentSettings
    {
        return $this->entry($form)?->getSettings() ?? PaymentSettings::defaultFor(array_keys($this->providers->enabled()));
    }

    #[\Override]
    public function anySendsInvoices(): bool
    {
        return $this->createQueryBuilder('entry')
            ->select('1')
            ->where('entry.settings.invoiceMode = :invoices')
            ->setParameter('invoices', InvoiceMode::OnPayment)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    #[\Override]
    public function anyHasOwnCustomersAbroad(): bool
    {
        return $this->createQueryBuilder('entry')
            ->select('1')
            ->where('entry.settings.salesRegion = :region')
            ->setParameter('region', SalesRegion::Abroad)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    #[\Override]
    public function anyHasOwnBusinessBuyers(): bool
    {
        return $this->createQueryBuilder('entry')
            ->select('1')
            ->where('entry.settings.buyers IN (:buyers)')
            ->setParameter('buyers', array_values(array_filter(Buyers::cases(), static fn (Buyers $buyers): bool => $buyers->includesBusinesses())))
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
