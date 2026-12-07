<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Fixtures\Extension;

use Yiggle\FormWizardBundle\Commerce\Application\OrderLine\AsOrderLineSource;
use Yiggle\FormWizardBundle\Commerce\Application\OrderLine\OrderLineSourceInterface;
use Yiggle\FormWizardBundle\Commerce\Application\OrderLine\SourceLine;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;

/**
 * A cart that adds workshop materials to the order of a workshop form, built on `@api` types only, as a host or shop
 * bridge would (FW-992). Empty until a test fills it.
 */
#[AsOrderLineSource(self::KEY, kind: WorkshopFormKind::KEY)]
final class WorkshopCartLineSource implements OrderLineSourceInterface
{
    public const string KEY = 'workshop_cart';

    /**
     * @var list<mixed>
     */
    private array $lines = [];

    private bool $failing = false;

    /**
     * @param list<mixed> $lines
     */
    public function fill(array $lines): void
    {
        $this->lines = $lines;
    }

    public function fillWithMaterials(): void
    {
        $this->fill([
            new SourceLine('Workbook', quantity: 2, unitCents: 1500, taxCategory: TaxCategory::Standard, itemReference: WorkshopOptionSource::ITEM_PREFIX . 'workbook', description: '<b>Printed</b> & bound'),
            new SourceLine('Parking', unitCents: 500, currency: 'EUR'),
        ]);
    }

    public function fail(): void
    {
        $this->failing = true;
    }

    #[\Override]
    public function lines(WizardFormInterface $form): array
    {
        if ($this->failing) {
            throw new \RuntimeException('The cart is unreachable.');
        }

        /** @var list<SourceLine> Deliberately unchecked: tests hand in what a misbehaving source would return. */
        return $this->lines;
    }
}
