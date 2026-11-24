<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\FormPaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;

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
